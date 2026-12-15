import 'dart:async';
import 'dart:typed_data';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/services/lifecycle_polling_controller.dart';
import '../../../core/state/base_view_model.dart';
import '../../auth/viewmodels/auth_view_model.dart';
import '../../orders/models/order_model.dart';
import '../models/chat_context_card_model.dart';
import '../models/conversation_model.dart';
import '../models/message_model.dart';
import '../models/violation_report_payload.dart';
import '../repositories/communication_engagement_repository.dart';

/// ViewModel managing Inbox conversations (M-CM-01), 1-on-1 Chat Room (M-CM-02),
/// HTTP Short-Polling ?after_id= (ADR-08), Emoji/Image/Video attachments,
/// and Violation Reporting / Blocking (M-CM-03).
class ChatViewModel extends BaseViewModel<List<ConversationModel>> {
  final CommunicationEngagementRepository repository;
  final int? currentUserId;
  final bool enablePolling;

  // Inbox state (exclusively sourced from GET /api/v1/conversations)
  final List<ConversationModel> _conversations = [];
  int _totalUnreadCount = 0;

  // Active chat room state
  ConversationModel? _currentConversation;
  final List<MessageModel> _messages = [];
  LifecyclePollingController? _pollingController;
  bool _isPollingInFlight = false;
  bool _isDisposed = false;
  bool _isSendingMessage = false;
  bool _isBlocked = false;
  bool _isReporting = false;

  // In-memory attachment cache for media/order previews sent within current session
  final Map<int, List<MessageModel>> _localSessionAttachments = {};
  int _localMessageSeq = 9000;
  int _optimisticTempIdSeq = 0;

  /// Active chat room short-polling cadence (2s sequential after previous poll completes).
  static const Duration roomPollInterval = Duration(seconds: 2);

  static const int maxVideoFileSizeBytes = 25 * 1024 * 1024; // 25 MB
  static const List<String> allowedVideoExtensions = [
    '.mp4',
    '.mov',
    '.m4v',
    '.webm',
    '.mkv',
    '.avi',
  ];

  ChatViewModel({
    required this.repository,
    this.currentUserId,
    this.enablePolling = true,
  });

  List<ConversationModel> get conversations =>
      List.unmodifiable(_conversations);
  int get totalUnreadCount => _totalUnreadCount;
  ConversationModel? get currentConversation => _currentConversation;
  List<MessageModel> get messages => List.unmodifiable(_messages);
  bool get isSendingMessage => _isSendingMessage;
  bool get isBlocked => _isBlocked;
  bool get isReporting => _isReporting;
  LifecyclePollingController? get pollingController => _pollingController;

  // ==========================================
  // INBOX ACTIONS (M-CM-01)
  // ==========================================

  /// Loads inbox conversations exclusively from GET /api/v1/conversations.
  Future<void> loadInbox() async {
    setLoading();
    try {
      final res = await repository.fetchConversations(
        currentUserId: currentUserId,
      );
      if (_isDisposed) return;

      _conversations.clear();
      _conversations.addAll(res.items);
      _totalUnreadCount = _conversations.fold(
        0,
        (sum, c) => sum + c.unreadCount,
      );
      setSuccess(List.unmodifiable(_conversations));
    } catch (e) {
      if (_isDisposed) return;
      _conversations.clear();
      _totalUnreadCount = 0;
      setError(e.toString());
    }
  }

  // ==========================================
  // ACTIVE CHAT ROOM ACTIONS (M-CM-02)
  // ==========================================

  void _startRoomPolling(int conversationId) {
    if (!enablePolling || _isBlocked || _isDisposed) return;
    _stopRoomPolling();
    _pollingController = LifecyclePollingController(
      interval: roomPollInterval,
      pollAction: () => _pollNewMessages(conversationId),
      autoStart: true,
      registerObserver: true,
    );
  }

  void _stopRoomPolling() {
    _pollingController?.dispose();
    _pollingController = null;
  }

  /// Pauses active room polling (e.g. when another route is pushed on top of ChatRoomScreen).
  void pauseRoomPolling() {
    _pollingController?.pause();
  }

  /// Resumes active room polling when ChatRoomScreen becomes visible again.
  void resumeRoomPolling({bool pollImmediately = false}) {
    if (_isDisposed || _isBlocked || _currentConversation == null) return;
    final controller = _pollingController;
    if (controller == null) return;
    controller.resume();
    if (pollImmediately) {
      unawaited(controller.triggerImmediate());
    }
  }

  void _clearLocalUnreadCount(int conversationId) {
    final idx = _conversations.indexWhere((c) => c.id == conversationId);
    if (idx != -1 && _conversations[idx].unreadCount > 0) {
      _conversations[idx] = _conversations[idx].copyWith(unreadCount: 0);
      _totalUnreadCount = _conversations.fold(
        0,
        (sum, c) => sum + c.unreadCount,
      );
    }
    if (_currentConversation?.id == conversationId &&
        _currentConversation!.unreadCount > 0) {
      _currentConversation = _currentConversation!.copyWith(unreadCount: 0);
    }
  }

  /// Enters a chat room, fetches initial history from backend, clears unread badge,
  /// and starts lifecycle-aware 2s short-polling.
  Future<void> enterChatRoom(
    int conversationId, {
    ChatContextCardModel? initialProductContext,
  }) async {
    _messages.clear();
    _currentConversation = null;
    _isBlocked = false;
    _stopRoomPolling();

    setLoading();
    try {
      final result = await repository.fetchMessages(
        conversationId,
        limit: 50,
        currentUserId: currentUserId,
      );
      if (_isDisposed) return;

      var conv = result['conversation'] as ConversationModel;
      final msgList = result['messages'] as List<MessageModel>;

      if (conv.pinnedContext == null && initialProductContext != null) {
        conv = conv.copyWith(pinnedContext: initialProductContext);
      }

      _currentConversation = conv.copyWith(unreadCount: 0);
      _isBlocked = conv.isBlocked;
      _messages.addAll(msgList);

      // Re-attach any local media/order preview cards sent during this session
      final localExtra = _localSessionAttachments[conversationId];
      if (localExtra != null) {
        for (final m in localExtra) {
          if (!_messages.any((e) => e.id == m.id)) {
            _messages.add(m);
          }
        }
      }

      // Backend GET /messages already marks opponent's unread messages as read;
      // sync local inbox badge immediately without firing a redundant POST /read.
      _clearLocalUnreadCount(conversationId);

      // Start lifecycle-aware sequential short-polling (2s interval)
      _startRoomPolling(conversationId);

      setSuccess(List.unmodifiable(_conversations));
    } catch (e) {
      if (_isDisposed) return;
      setError(e.toString());
    }
  }

  /// Computes the highest persisted server message ID for ?after_id= incremental polling,
  /// excluding optimistic (negative ID) and local-only attachment messages.
  int? _latestPersistedServerMessageId() {
    int? maxId;
    for (final m in _messages) {
      if (!m.isLocalDemoAttachment && !m.isOptimistic && m.id > 0) {
        if (maxId == null || m.id > maxId) {
          maxId = m.id;
        }
      }
    }
    return maxId;
  }

  /// Incremental polling of new messages (?after_id={lastId}) every 2 seconds while active.
  Future<void> _pollNewMessages(int conversationId) async {
    if (_isDisposed ||
        _isPollingInFlight ||
        _isBlocked ||
        _currentConversation == null ||
        _currentConversation!.id != conversationId) {
      return;
    }
    _isPollingInFlight = true;

    final int? lastId = _latestPersistedServerMessageId();

    try {
      final result = await repository.fetchMessages(
        conversationId,
        afterId: lastId,
        limit: 50,
        currentUserId: currentUserId,
      );
      if (_isDisposed || _currentConversation?.id != conversationId) return;

      final newMessages = result['messages'] as List<MessageModel>;
      final updatedConv = result['conversation'] as ConversationModel;

      var stateChanged = false;

      if (updatedConv.isBlocked != _isBlocked) {
        _isBlocked = updatedConv.isBlocked;
        _currentConversation = updatedConv.copyWith(
          pinnedContext:
              updatedConv.pinnedContext ?? _currentConversation?.pinnedContext,
        );
        stateChanged = true;
        if (_isBlocked) {
          _stopRoomPolling();
        }
      }

      if (newMessages.isNotEmpty) {
        var hasIncomingFromPartner = false;
        MessageModel? latestAdded;

        for (final msg in newMessages) {
          if (_messages.any((existing) => existing.id == msg.id)) {
            continue;
          }

          // Reconcile if poll delivered our own message before the POST response returned
          if (msg.isMine) {
            final matchingOptimisticIdx = _messages.indexWhere(
              (existing) =>
                  existing.isSending &&
                  existing.isMine &&
                  existing.content == msg.content &&
                  existing.attachedProductId == msg.attachedProductId,
            );
            if (matchingOptimisticIdx != -1) {
              _messages[matchingOptimisticIdx] = msg;
              stateChanged = true;
              latestAdded = msg;
              continue;
            }
          }

          _messages.add(msg);
          stateChanged = true;
          latestAdded = msg;
          if (!msg.isMine) {
            hasIncomingFromPartner = true;
          }
        }

        if (stateChanged) {
          if (latestAdded != null && latestAdded.content.isNotEmpty) {
            _updateInboxPreview(conversationId, latestAdded.content);
          }
          if (hasIncomingFromPartner) {
            _clearLocalUnreadCount(conversationId);
          }
        }
      }

      if (stateChanged) {
        notifyListeners();
      }
    } catch (_) {
      // Swallowed during background short polling
    } finally {
      _isPollingInFlight = false;
    }
  }

  /// Sends a new text/emoji message using Optimistic UI:
  /// 1. Immediately inserts a temporary sending message into the room & updates preview.
  /// 2. Fires POST /api/v1/conversations/{id}/messages without locking the composer.
  /// 3. Directly replaces the temporary message with the server object from POST response
  ///    (no extra GET reload), or marks it failed with retry support on error.
  Future<bool> sendMessage(String text, {int? attachedProductId}) async {
    final conversation = _currentConversation;
    if (conversation == null || _isBlocked) return false;
    final trimmed = text.trim();
    if (trimmed.isEmpty) return false;

    final conversationId = conversation.id;
    final tempId = --_optimisticTempIdSeq;
    final optimisticMsg = MessageModel(
      id: tempId,
      conversationId: conversationId,
      senderId: currentUserId ?? 0,
      senderName: 'Bạn',
      content: trimmed,
      attachedProductId: attachedProductId,
      isMine: true,
      isRead: false,
      createdAt: DateTime.now(),
      deliveryStatus: MessageDeliveryStatus.sending,
    );

    _messages.add(optimisticMsg);
    _updateInboxPreview(conversationId, trimmed);
    notifyListeners();

    return _dispatchOptimisticMessage(
      conversationId: conversationId,
      tempId: tempId,
      content: trimmed,
      attachedProductId: attachedProductId,
    );
  }

  /// Retries sending a previously failed optimistic message in place.
  Future<bool> retryMessage(int tempMessageId) async {
    final conversation = _currentConversation;
    if (conversation == null || _isBlocked) return false;

    final idx = _messages.indexWhere((m) => m.id == tempMessageId);
    if (idx == -1) return false;

    final failedMsg = _messages[idx];
    if (!failedMsg.isFailed) return false;

    _messages[idx] = failedMsg.copyWith(
      deliveryStatus: MessageDeliveryStatus.sending,
      clearErrorMessage: true,
    );
    notifyListeners();

    return _dispatchOptimisticMessage(
      conversationId: conversation.id,
      tempId: tempMessageId,
      content: failedMsg.content,
      attachedProductId: failedMsg.attachedProductId,
    );
  }

  /// Removes a failed optimistic message if the user chooses to discard it.
  void removeFailedMessage(int tempMessageId) {
    final idx = _messages.indexWhere(
      (m) => m.id == tempMessageId && m.isFailed,
    );
    if (idx == -1) return;
    _messages.removeAt(idx);
    notifyListeners();
  }

  Future<bool> _dispatchOptimisticMessage({
    required int conversationId,
    required int tempId,
    required String content,
    int? attachedProductId,
  }) async {
    try {
      final serverMsg = await repository.sendMessage(
        conversationId,
        content: content,
        attachedProductId: attachedProductId,
        currentUserId: currentUserId,
      );
      if (_isDisposed) return true;

      if (_currentConversation?.id == conversationId) {
        final tempIdx = _messages.indexWhere((m) => m.id == tempId);
        final alreadyInsertedByPoll = _messages.any(
          (m) => m.id == serverMsg.id,
        );

        if (alreadyInsertedByPoll) {
          if (tempIdx != -1) {
            _messages.removeAt(tempIdx);
          }
        } else if (tempIdx != -1) {
          _messages[tempIdx] = serverMsg;
        } else {
          _messages.add(serverMsg);
        }

        _updateInboxPreview(
          conversationId,
          serverMsg.content.isNotEmpty ? serverMsg.content : content,
        );
        notifyListeners();
      }
      return true;
    } catch (_) {
      if (_isDisposed) return false;

      if (_currentConversation?.id == conversationId) {
        final tempIdx = _messages.indexWhere((m) => m.id == tempId);
        if (tempIdx != -1) {
          _messages[tempIdx] = _messages[tempIdx].copyWith(
            deliveryStatus: MessageDeliveryStatus.failed,
            errorMessage: 'Không gửi được. Nhấn để gửi lại.',
          );
          notifyListeners();
        }
      }
      return false;
    }
  }

  /// Sends an image attachment in the active chat room.
  /// Displays immediately in chat with local preview (since backend message upload endpoint is text-only).
  Future<bool> sendImageAttachment({
    String? mediaPath,
    Uint8List? mediaBytes,
    String? caption,
    String? fileName,
  }) async {
    if (_currentConversation == null || _isBlocked) return false;
    if ((mediaPath == null || mediaPath.isEmpty) && mediaBytes == null) {
      return false;
    }

    _isSendingMessage = true;
    notifyListeners();

    final cleanCaption = (caption ?? '').trim();
    final msg = MessageModel(
      id: ++_localMessageSeq,
      conversationId: _currentConversation!.id,
      senderId: currentUserId ?? 1,
      senderName: 'Bạn',
      content: cleanCaption,
      isMine: true,
      isRead: true,
      createdAt: DateTime.now(),
      mediaType: 'IMAGE',
      mediaPath: mediaPath,
      mediaBytes: mediaBytes,
      mediaFileName: fileName ?? 'anh_san_pham.jpg',
      isLocalDemoAttachment: true,
    );

    _appendLocalMessage(
      msg,
      previewText: cleanCaption.isNotEmpty
          ? '📷 $cleanCaption'
          : '📷 Đã gửi một hình ảnh',
    );

    _isSendingMessage = false;
    notifyListeners();
    return true;
  }

  /// Validates and sends a video attachment in the active chat room.
  /// Returns null on success, or a Vietnamese validation error message if invalid.
  Future<String?> sendVideoAttachment({
    required String mediaPath,
    String? caption,
    String? fileName,
    String? durationLabel,
    int? fileSizeBytes,
  }) async {
    if (_currentConversation == null || _isBlocked) {
      return 'Không thể gửi video trong cuộc trò chuyện này.';
    }

    if (fileSizeBytes != null && fileSizeBytes > maxVideoFileSizeBytes) {
      return 'Video vượt quá giới hạn 25MB. Vui lòng chọn clip ngắn hơn.';
    }

    final checkName = (fileName ?? mediaPath).toLowerCase();
    if (checkName.contains('.') &&
        !allowedVideoExtensions.any((ext) => checkName.endsWith(ext))) {
      return 'Định dạng video chưa được hỗ trợ (hỗ trợ MP4, MOV, WEBM).';
    }

    _isSendingMessage = true;
    notifyListeners();

    final cleanCaption = (caption ?? '').trim();
    final msg = MessageModel(
      id: ++_localMessageSeq,
      conversationId: _currentConversation!.id,
      senderId: currentUserId ?? 1,
      senderName: 'Bạn',
      content: cleanCaption,
      isMine: true,
      isRead: true,
      createdAt: DateTime.now(),
      mediaType: 'VIDEO',
      mediaPath: mediaPath,
      mediaFileName: fileName ?? 'video_san_pham.mp4',
      mediaDurationLabel: durationLabel ?? '0:12',
      isLocalDemoAttachment: true,
    );

    _appendLocalMessage(
      msg,
      previewText: cleanCaption.isNotEmpty
          ? '🎬 $cleanCaption'
          : '🎬 Đã gửi một video',
    );

    _isSendingMessage = false;
    notifyListeners();
    return null;
  }

  /// Sends a structured Order Card attachment in the active chat room so buyer
  /// and seller can discuss order status, shipping, or support seamlessly.
  Future<bool> sendOrderAttachment({
    required OrderModel order,
    String? caption,
  }) async {
    if (_currentConversation == null || _isBlocked) return false;

    _isSendingMessage = true;
    notifyListeners();

    final primaryItem = order.items.isNotEmpty ? order.items.first : null;
    final cleanCaption = (caption ?? '').trim();
    final orderCard = ChatContextCardModel(
      contextType: 'ORDER',
      referenceId: order.id,
      referenceCode: order.orderCode,
      title: primaryItem != null && primaryItem.productTitle.isNotEmpty
          ? primaryItem.productTitle
          : 'Đơn hàng #${order.orderCode}',
      thumbnailUrl: primaryItem?.primaryImageUrl,
      priceOrTotal: order.totalAmount,
      status: order.orderStatus,
    );

    final msg = MessageModel(
      id: ++_localMessageSeq,
      conversationId: _currentConversation!.id,
      senderId: currentUserId ?? 1,
      senderName: 'Bạn',
      content: cleanCaption,
      attachedOrder: orderCard,
      isMine: true,
      isRead: true,
      createdAt: DateTime.now(),
      mediaType: 'ORDER',
      isLocalDemoAttachment: true,
    );

    _appendLocalMessage(
      msg,
      previewText: '📦 Đã gửi đơn hàng #${order.orderCode}',
    );

    // Best-effort sync of a companion reference note to backend
    try {
      await repository.sendMessage(
        _currentConversation!.id,
        content: cleanCaption.isNotEmpty
            ? '[Đơn hàng #${order.orderCode}] $cleanCaption'
            : 'Mình vừa đính kèm đơn hàng #${order.orderCode} để trao đổi thêm.',
        currentUserId: currentUserId,
      );
    } catch (_) {
      // Keep local interactive order card visible
    }

    _isSendingMessage = false;
    notifyListeners();
    return true;
  }

  void _appendLocalMessage(MessageModel msg, {required String previewText}) {
    _messages.add(msg);
    _localSessionAttachments.putIfAbsent(msg.conversationId, () => []).add(msg);
    _updateInboxPreview(msg.conversationId, previewText);
  }

  void _updateInboxPreview(int conversationId, String previewText) {
    final idx = _conversations.indexWhere((c) => c.id == conversationId);
    if (idx != -1) {
      _conversations[idx] = _conversations[idx].copyWith(
        lastMessagePreview: previewText,
        lastMessageAt: DateTime.now(),
        unreadCount: 0,
      );
      _totalUnreadCount = _conversations.fold(
        0,
        (sum, c) => sum + c.unreadCount,
      );
    }
  }

  // ==========================================
  // REPORT & BLOCK ACTIONS (M-CM-03)
  // ==========================================

  /// Submits a violation report and locks chat if blocking is enabled
  Future<bool> reportAndBlock(ViolationReportPayload payload) async {
    _isReporting = true;
    notifyListeners();

    try {
      final success = await repository.submitReport(payload);
      if (success && payload.blockConversation) {
        _markCurrentConversationBlocked();
      }

      _isReporting = false;
      notifyListeners();
      return success;
    } catch (_) {
      _isReporting = false;
      notifyListeners();
      return false;
    }
  }

  void _markCurrentConversationBlocked() {
    _isBlocked = true;
    _stopRoomPolling();
    if (_currentConversation != null) {
      final updated = _currentConversation!.copyWith(isBlocked: true);
      _currentConversation = updated;
      final idx = _conversations.indexWhere((c) => c.id == updated.id);
      if (idx != -1) {
        _conversations[idx] = _conversations[idx].copyWith(isBlocked: true);
      }
    }
  }

  /// Exits chat room and cleans up polling resources
  void exitChatRoom() {
    _stopRoomPolling();
    _currentConversation = null;
    _messages.clear();
  }

  void leaveChatRoom() => exitChatRoom();

  /// Helper to report a violation from M-CM-03 modal
  Future<bool> reportViolation({
    required int conversationId,
    required String reasonCategory,
    required String description,
    bool blockConversation = true,
  }) async {
    final payload = ViolationReportPayload(
      targetType: 'CONVERSATION',
      targetId: conversationId,
      reasonCategory: reasonCategory,
      description: description,
      blockConversation: blockConversation,
    );
    return reportAndBlock(payload);
  }

  @override
  void dispose() {
    _isDisposed = true;
    _stopRoomPolling();
    super.dispose();
  }
}

/// Riverpod provider for ChatViewModel
final chatViewModelProvider =
    ChangeNotifierProvider.autoDispose<ChatViewModel>((ref) {
      final repo = ref.watch(communicationEngagementRepositoryProvider);
      final authVm = ref.watch(authViewModelProvider);
      return ChatViewModel(
        repository: repo,
        currentUserId: authVm.currentUser?.id,
      );
    });
