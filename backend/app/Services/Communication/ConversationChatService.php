<?php

namespace App\Services\Communication;

use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\RolePermissionDeniedException;
use App\Exceptions\SelfTransactionForbiddenException;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConversationChatService
{
    /**
     * List user conversations with participant details and unread messages count.
     */
    public function listUserConversations(User $user, int $perPage = 15): LengthAwarePaginator
    {
        return Conversation::where(function ($q) use ($user) {
            $q->where('user_one_id', $user->id)
                ->orWhere('user_two_id', $user->id);
        })
            ->with([
                'userOne.profile',
                'userOne.sellerProfile',
                'userTwo.profile',
                'userTwo.sellerProfile',
                'contextProduct.primaryImage',
                'contextOrder',
            ])
            ->withCount([
                'messages as unread_count' => function ($q) use ($user) {
                    $q->where('sender_id', '!=', $user->id)
                        ->where('is_read', false);
                },
            ])
            ->orderByRaw('last_message_at DESC NULLS LAST, id DESC')
            ->paginate($perPage);
    }

    /**
     * Start a new conversation or retrieve an existing one between two users (OQ-P6-03, BR-AC-02).
     */
    public function startOrGetConversation(
        User $sender,
        int $recipientId,
        ?int $contextProductId = null,
        ?int $contextOrderId = null
    ): Conversation {
        if ($sender->id === $recipientId) {
            throw new SelfTransactionForbiddenException('Không thể bắt đầu cuộc trò chuyện với chính mình (BR-AC-02).');
        }

        $recipient = User::findOrFail($recipientId);

        [$userOneId, $userTwoId] = Conversation::normalizeParticipants($sender->id, $recipient->id);

        return DB::transaction(function () use ($userOneId, $userTwoId, $contextProductId, $contextOrderId) {
            $conversation = Conversation::firstOrCreate(
                ['user_one_id' => $userOneId, 'user_two_id' => $userTwoId],
                ['context_product_id' => $contextProductId, 'context_order_id' => $contextOrderId]
            );

            $updates = array_filter([
                'context_product_id' => $contextProductId,
                'context_order_id' => $contextOrderId,
            ], fn ($v) => ! is_null($v));

            if (! empty($updates)) {
                $conversation->update($updates);
            }

            return $conversation->fresh([
                'userOne.profile',
                'userOne.sellerProfile',
                'userTwo.profile',
                'userTwo.sellerProfile',
                'contextProduct.primaryImage',
                'contextOrder',
            ]);
        });
    }

    /**
     * Incremental short-polling of messages (ADR-08, NFR-PER-03).
     */
    public function pollMessages(
        User $viewer,
        Conversation $conversation,
        ?int $afterId = null,
        int $limit = 50
    ): array {
        $isParticipant = $viewer->id === (int) $conversation->user_one_id
            || $viewer->id === (int) $conversation->user_two_id;

        if (! $isParticipant && ! $viewer->isInternalStaff()) {
            throw new RolePermissionDeniedException('Bạn không có quyền truy cập cuộc trò chuyện này.');
        }

        $isIncremental = $afterId !== null && $afterId > 0;
        $query = Message::where('conversation_id', $conversation->id);

        if ($isIncremental) {
            $messages = $query->where('id', '>', $afterId)
                ->with(['sender.profile', 'attachedProduct.primaryImage'])
                ->orderBy('id', 'asc')
                ->limit($limit)
                ->get();
        } else {
            $messages = $query->with(['sender.profile', 'attachedProduct.primaryImage'])
                ->orderBy('id', 'desc')
                ->limit($limit)
                ->get()
                ->reverse()
                ->values();
        }

        // Mark opponent's unread messages as read if viewer is participant.
        // For incremental polls (?after_id=), only run the UPDATE when new unread opponent messages arrived.
        $shouldMarkRead = $isParticipant && (
            ! $isIncremental
            || $messages->contains(fn (Message $m) => (int) $m->sender_id !== $viewer->id && ! $m->is_read)
        );

        if ($shouldMarkRead) {
            Message::where('conversation_id', $conversation->id)
                ->where('sender_id', '!=', $viewer->id)
                ->where('is_read', false)
                ->update([
                    'is_read' => true,
                    'read_at' => now(),
                ]);
        }

        // Load only the relations required by ConversationResource (avoid redundant fresh() and unused participant queries)
        $relationsToLoad = [];
        if ($viewer->id === (int) $conversation->user_one_id) {
            $relationsToLoad[] = 'userTwo.profile:id,user_id,avatar_url';
            $relationsToLoad[] = 'userTwo.sellerProfile:id,user_id,shop_slug,trust_score';
        } elseif ($viewer->id === (int) $conversation->user_two_id) {
            $relationsToLoad[] = 'userOne.profile:id,user_id,avatar_url';
            $relationsToLoad[] = 'userOne.sellerProfile:id,user_id,shop_slug,trust_score';
        } else {
            $relationsToLoad[] = 'userOne.profile:id,user_id,avatar_url';
            $relationsToLoad[] = 'userOne.sellerProfile:id,user_id,shop_slug,trust_score';
            $relationsToLoad[] = 'userTwo.profile:id,user_id,avatar_url';
            $relationsToLoad[] = 'userTwo.sellerProfile:id,user_id,shop_slug,trust_score';
        }

        if ($conversation->context_product_id !== null) {
            $relationsToLoad[] = 'contextProduct.primaryImage';
        }
        if ($conversation->context_order_id !== null) {
            $relationsToLoad[] = 'contextOrder';
        }

        $conversation->loadMissing($relationsToLoad);

        return [
            'conversation' => $conversation,
            'messages' => $messages,
        ];
    }

    /**
     * Send a new message within an active conversation.
     * Keeps the write transaction minimal and avoids redundant user/product queries.
     */
    public function sendMessage(
        User $sender,
        Conversation $conversation,
        string $messageText,
        ?int $attachedProductId = null
    ): Message {
        if (
            $sender->id !== (int) $conversation->user_one_id
            && $sender->id !== (int) $conversation->user_two_id
        ) {
            throw new RolePermissionDeniedException('Bạn không có quyền gửi tin nhắn trong cuộc trò chuyện này.');
        }

        if ($conversation->blocked_by_user_id !== null) {
            throw new InvalidStateTransitionException('Cuộc trò chuyện này đã bị chặn nên không thể gửi thêm tin nhắn.');
        }

        $trimmedText = trim($messageText);

        $message = DB::transaction(function () use ($sender, $conversation, $trimmedText, $attachedProductId) {
            $created = Message::create([
                'conversation_id' => $conversation->id,
                'sender_id' => $sender->id,
                'message_text' => $trimmedText,
                'attached_product_id' => $attachedProductId,
                'is_read' => false,
            ]);

            $conversationUpdates = [
                'last_message_preview' => Str::limit($trimmedText, 200),
                'last_message_at' => now(),
            ];

            if ($attachedProductId !== null) {
                $conversationUpdates['context_product_id'] = $attachedProductId;
            }

            $conversation->update($conversationUpdates);

            return $created;
        });

        // Reuse the already-authenticated $sender instead of re-querying users table
        $sender->loadMissing('profile:id,user_id,avatar_url');
        $message->setRelation('sender', $sender);

        // Only query attachedProduct when a product ID is actually provided
        if ($attachedProductId !== null) {
            $message->load('attachedProduct.primaryImage');
        }

        return $message;
    }

    /**
     * Mark all unread messages from the other participant as read for this conversation.
     *
     * @throws RolePermissionDeniedException
     */
    public function markAsRead(User $viewer, Conversation $conversation): array
    {
        if (
            (int) $viewer->id !== (int) $conversation->user_one_id
            && (int) $viewer->id !== (int) $conversation->user_two_id
        ) {
            throw new RolePermissionDeniedException('Bạn không có quyền đánh dấu đã đọc cuộc trò chuyện này.');
        }

        $markedCount = Message::where('conversation_id', $conversation->id)
            ->where('sender_id', '!=', $viewer->id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        return [
            'conversation_id' => $conversation->id,
            'marked_read_count' => $markedCount,
            'unread_count' => 0,
        ];
    }
}
