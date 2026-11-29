<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Engagement\SendMessageRequest;
use App\Http\Requests\Api\V1\Engagement\StartConversationRequest;
use App\Http\Resources\Api\V1\ConversationResource;
use App\Http\Resources\Api\V1\MessageResource;
use App\Models\Conversation;
use App\Services\Communication\ConversationChatService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConversationController extends Controller
{
    public function __construct(
        protected ConversationChatService $chatService
    ) {}

    /**
     * List user conversations with unread counts.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->input('per_page', 15);
        $paginator = $this->chatService->listUserConversations($request->user(), $perPage);

        return ApiResponse::paginated(
            $paginator,
            ConversationResource::collection($paginator->getCollection()),
            'Lấy danh sách cuộc trò chuyện thành công.'
        );
    }

    /**
     * Start a new conversation or retrieve existing one.
     */
    public function store(StartConversationRequest $request): JsonResponse
    {
        $contextProductId = $request->filled('context_product_id')
            ? (int) $request->input('context_product_id')
            : null;
        $contextOrderId = $request->filled('context_order_id')
            ? (int) $request->input('context_order_id')
            : null;

        $conversation = $this->chatService->startOrGetConversation(
            $request->user(),
            (int) $request->input('recipient_id'),
            $contextProductId,
            $contextOrderId
        );

        if ($request->filled('initial_message')) {
            $this->chatService->sendMessage(
                $request->user(),
                $conversation,
                (string) $request->input('initial_message'),
                $contextProductId
            );
            $conversation->refresh();
        }

        return ApiResponse::created(
            new ConversationResource($conversation),
            'Khởi tạo cuộc trò chuyện thành công.'
        );
    }

    /**
     * Incremental short-polling of conversation messages (ADR-08, NFR-PER-03).
     */
    public function messages(Request $request, int $id): JsonResponse
    {
        $conversation = Conversation::findOrFail($id);
        $afterId = $request->has('after_id') ? (int) $request->input('after_id') : null;
        $limit = (int) $request->input('limit', 50);

        $result = $this->chatService->pollMessages(
            $request->user(),
            $conversation,
            $afterId,
            $limit
        );

        return ApiResponse::success([
            'conversation' => new ConversationResource($result['conversation']),
            'messages' => MessageResource::collection($result['messages']),
        ], 'Lấy tin nhắn thành công.');
    }

    /**
     * Send a new message to the conversation.
     */
    public function sendMessage(SendMessageRequest $request, int $id): JsonResponse
    {
        $conversation = Conversation::findOrFail($id);

        $attachedProductId = $request->filled('attached_product_id')
            ? (int) $request->input('attached_product_id')
            : null;

        $message = $this->chatService->sendMessage(
            $request->user(),
            $conversation,
            (string) $request->input('message_text'),
            $attachedProductId
        );

        return ApiResponse::created(
            new MessageResource($message),
            'Gửi tin nhắn thành công.'
        );
    }

    /**
     * Mark all unread messages in a conversation as read (POST /api/v1/conversations/{id}/read).
     */
    public function markAsRead(Request $request, int $id): JsonResponse
    {
        $conversation = Conversation::findOrFail($id);
        $result = $this->chatService->markAsRead($request->user(), $conversation);

        return ApiResponse::success(
            $result,
            'Đã đánh dấu tất cả tin nhắn trong cuộc trò chuyện là đã đọc.'
        );
    }
}
