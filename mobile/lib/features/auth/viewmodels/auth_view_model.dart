import 'dart:async';
import 'dart:convert';
import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../../../core/error/api_exception.dart';
import '../../../core/error/error_code_enum.dart';
import '../../../core/services/secure_token_storage.dart';
import '../../../core/state/base_view_model.dart';
import '../../../core/theme/seasonal_decor_provider.dart';
import '../models/bootstrap_model.dart';
import '../models/user_model.dart';
import '../repositories/auth_repository.dart';
import '../../profile/repositories/profile_repository.dart';

const String kHasSeenOnboardingKey = 'has_seen_onboarding';

/// AuthViewModel manages global authentication state, token lifecycle, and account suspension alerts (BR-AC-04)
class AuthViewModel extends BaseViewModel<UserModel?> {
  final AuthRepository authRepository;
  final ProfileRepository profileRepository;
  final SecureTokenStorage tokenStorage;
  final SeasonalDecorNotifier seasonalDecorNotifier;
  final SharedPreferences? prefs;

  UserModel? _currentUser;
  BootstrapModel? _bootstrapConfig;
  bool _hasSeenOnboarding = false;
  bool _hasRestoredSession = false;
  bool _isRefreshingProfile = false;
  int _authGeneration = 0;
  String? _sessionSuspendedReason;
  StreamSubscription<AuthSessionAlert>? _alertSubscription;

  AuthViewModel({
    required this.authRepository,
    required this.profileRepository,
    required this.tokenStorage,
    required this.seasonalDecorNotifier,
    this.prefs,
  }) {
    _hydrateSynchronously();
    _listenToSessionAlerts();
  }

  UserModel? get currentUser => _currentUser;
  BootstrapModel? get bootstrapConfig => _bootstrapConfig;
  bool get isAuthenticated => _currentUser != null && tokenStorage.hasCachedToken;
  bool get hasSeenOnboarding => _hasSeenOnboarding;
  bool get hasRestoredSession => _hasRestoredSession;
  String? get sessionSuspendedReason => _sessionSuspendedReason;

  void _hydrateSynchronously() {
    if (prefs != null) {
      _hasSeenOnboarding = prefs!.getBool(kHasSeenOnboardingKey) ?? false;
    }

    if (tokenStorage.hasCachedToken) {
      authRepository.dioClient.setAuthToken(tokenStorage.cachedAccessToken);
      _currentUser = _decodeUserFromJson(tokenStorage.cachedUserJson) ??
          _buildFallbackUser(
            id: tokenStorage.cachedUserId,
            email: tokenStorage.cachedUserEmail,
            role: tokenStorage.cachedUserRole,
          );
    }
  }

  UserModel? _decodeUserFromJson(String? rawJson) {
    if (rawJson == null || rawJson.trim().isEmpty) {
      return null;
    }
    try {
      final decoded = jsonDecode(rawJson);
      if (decoded is Map<String, dynamic>) {
        return UserModel.fromJson(decoded);
      }
      if (decoded is Map) {
        return UserModel.fromJson(Map<String, dynamic>.from(decoded));
      }
    } catch (_) {
      // Ignore malformed cached user JSON; fallback user or /profile refresh will recover it
    }
    return null;
  }

  UserModel _buildFallbackUser({
    int? id,
    String? email,
    String? role,
  }) {
    final safeEmail = (email ?? '').trim();
    final emailLocalPart = safeEmail.contains('@')
        ? safeEmail.split('@').first.trim()
        : '';
    return UserModel(
      id: id ?? 0,
      displayName: emailLocalPart.isNotEmpty ? emailLocalPart : 'Thành viên',
      email: safeEmail,
      role: (role != null && role.trim().isNotEmpty) ? role.trim() : 'buyer_seller',
      status: 'ACTIVE',
    );
  }

  ApiException? _extractApiException(Object error) {
    if (error is ApiException) {
      return error;
    }
    if (error is DioException) {
      if (error.error is ApiException) {
        return error.error as ApiException;
      }
      final statusCode = error.response?.statusCode;
      if (statusCode != null) {
        final rawData = error.response?.data;
        final data = rawData is Map<String, dynamic>
            ? rawData
            : (rawData is Map ? Map<String, dynamic>.from(rawData) : null);
        return ApiException.fromResponse(
          statusCode: statusCode,
          data: data,
        );
      }
    }
    return null;
  }

  bool _isUnauthorizedError(Object error) {
    final apiError = _extractApiException(error);
    if (apiError == null) return false;
    return apiError.statusCode == 401 ||
        apiError.errorCodeEnum == ErrorCodeEnum.unauthenticated;
  }

  bool _isAccountSuspendedError(Object error) {
    final apiError = _extractApiException(error);
    if (apiError == null) return false;
    return apiError.errorCodeEnum == ErrorCodeEnum.accountSuspended ||
        (apiError.statusCode == 403 &&
            apiError.errorCode == 'ACCOUNT_SUSPENDED');
  }

  void _listenToSessionAlerts() {
    _alertSubscription = tokenStorage.sessionAlerts.listen((alert) {
      _authGeneration++;
      unawaited(tokenStorage.clearTokens());
      authRepository.dioClient.setAuthToken(null);
      if (alert.type == AuthSessionAlertType.accountSuspended) {
        _sessionSuspendedReason = alert.message;
        _currentUser = null;
        setError(alert.message);
      } else if (alert.type == AuthSessionAlertType.unauthenticated) {
        _currentUser = null;
        setEmpty('Phiên đăng nhập đã hết hạn.');
      }
    });
  }

  /// Restores saved token and user profile from persistent storage BEFORE initial navigation.
  /// Immediately attaches Bearer header and marks user authenticated without waiting for /profile,
  /// then validates/refreshes the profile silently in the background.
  Future<void> restoreSession({bool refreshInBackground = true}) async {
    try {
      final p = prefs ?? await SharedPreferences.getInstance();
      _hasSeenOnboarding = p.getBool(kHasSeenOnboardingKey) ?? false;
    } catch (_) {}

    final token = (await tokenStorage.getAccessToken())?.trim();
    if (token == null || token.isEmpty) {
      await tokenStorage.clearTokens();
      authRepository.dioClient.setAuthToken(null);
      _currentUser = null;
      _hasRestoredSession = true;
      notifyListeners();
      return;
    }

    // Attach Bearer header immediately for all subsequent requests
    authRepository.dioClient.setAuthToken(token);

    if (_currentUser == null) {
      final cachedJson = await tokenStorage.getUserJson();
      final parsedUser = _decodeUserFromJson(cachedJson);
      if (parsedUser != null) {
        _currentUser = parsedUser;
      } else {
        final userId = await tokenStorage.getUserId();
        final email = await tokenStorage.getUserEmail();
        final role = await tokenStorage.getUserRole();
        _currentUser = _buildFallbackUser(
          id: userId,
          email: email,
          role: role,
        );
      }
    }

    _hasRestoredSession = true;

    final cachedProfile = _currentUser?.profile;
    if (cachedProfile != null) {
      unawaited(seasonalDecorNotifier.setEnabled(cachedProfile.seasonalDecorEnabled));
    }

    setSuccess(_currentUser);

    if (refreshInBackground) {
      unawaited(_refreshProfileSilently());
    }
  }

  /// Silently validates token against GET /api/v1/profile and updates persisted user JSON.
  /// Only clears token and logs out on HTTP 401 Unauthorized or 403 ACCOUNT_SUSPENDED.
  Future<void> _refreshProfileSilently() async {
    if (_isRefreshingProfile || isDisposed) return;

    final token =
        (tokenStorage.cachedAccessToken ?? await tokenStorage.getAccessToken())
            ?.trim();
    if (token == null || token.isEmpty) {
      authRepository.dioClient.setAuthToken(null);
      return;
    }

    _isRefreshingProfile = true;
    final generation = _authGeneration;

    try {
      final profileSummary = await profileRepository.fetchMyProfile();
      if (isDisposed || generation != _authGeneration) return;

      _currentUser = profileSummary.user;
      await tokenStorage.saveUserJson(jsonEncode(profileSummary.user.toJson()));

      // Sync user's saved seasonal decor preference (NFR-UX-02)
      final decorEnabled = _currentUser?.profile?.seasonalDecorEnabled ?? true;
      await seasonalDecorNotifier.setEnabled(decorEnabled);

      setSuccess(_currentUser);
    } catch (e) {
      if (isDisposed || generation != _authGeneration) return;

      if (_isUnauthorizedError(e)) {
        _authGeneration++;
        await tokenStorage.clearTokens();
        authRepository.dioClient.setAuthToken(null);
        _currentUser = null;
        setEmpty('Phiên đăng nhập đã hết hạn.');
      } else if (_isAccountSuspendedError(e)) {
        final apiErr = _extractApiException(e);
        _authGeneration++;
        await tokenStorage.clearTokens();
        authRepository.dioClient.setAuthToken(null);
        _currentUser = null;
        _sessionSuspendedReason = apiErr?.message ??
            'Tài khoản của bạn đã bị tạm khóa. Vui lòng liên hệ quản trị viên.';
        setError(_sessionSuspendedReason!);
      }
      // Keep restored token & user intact on transient network/server errors
    } finally {
      _isRefreshingProfile = false;
    }
  }

  /// Initializes system bootstrap and checks saved session (M-AU-01)
  Future<void> initializeBootstrap() async {
    await runCatching(() async {
      // 1. Immediately restore persisted token & user so session is never dropped during load
      await restoreSession(refreshInBackground: false);

      // 2. Fetch Bootstrap configuration (non-fatal if offline)
      try {
        _bootstrapConfig = await authRepository.fetchBootstrap();
      } catch (_) {}

      // 3. Verify existing session against /profile only when a non-empty token exists
      final savedToken =
          (tokenStorage.cachedAccessToken ?? await tokenStorage.getAccessToken())
              ?.trim();
      if (savedToken != null && savedToken.isNotEmpty) {
        await _refreshProfileSilently();
      } else {
        authRepository.dioClient.setAuthToken(null);
        _currentUser = null;
      }

      return _currentUser;
    });
  }

  /// Authenticates user credentials via POST /api/v1/auth/login and syncs seasonal decor (M-AU-03).
  Future<void> login({
    required String email,
    required String password,
  }) async {
    _sessionSuspendedReason = null;
    await runCatching(() async {
      final user = await authRepository.login(email: email, password: password);
      _authGeneration++;
      _currentUser = user;
      _hasRestoredSession = true;

      // Sync seasonal decor setting
      final decorEnabled = user.profile?.seasonalDecorEnabled ?? true;
      await seasonalDecorNotifier.setEnabled(decorEnabled);

      return user;
    });
  }

  /// Registers unified Buyer/Seller account (BR-AC-01, M-AU-04)
  Future<void> register({
    required String displayName,
    required String email,
    String? phone,
    required String password,
    required String passwordConfirmation,
  }) async {
    _sessionSuspendedReason = null;
    await runCatching(() async {
      final user = await authRepository.register(
        displayName: displayName,
        email: email,
        phone: phone,
        password: password,
        passwordConfirmation: passwordConfirmation,
      );
      _authGeneration++;
      _currentUser = user;
      _hasRestoredSession = true;

      final decorEnabled = user.profile?.seasonalDecorEnabled ?? true;
      await seasonalDecorNotifier.setEnabled(decorEnabled);

      return user;
    });
  }

  /// Logs out active user, wipes persisted token from storage, and triggers Auth Gate redirect to /login
  Future<void> logout() async {
    _authGeneration++;
    setLoading();
    try {
      await authRepository.logout();
    } catch (_) {
      // Ignore server/network logout errors; local session must always be cleared
    } finally {
      await tokenStorage.clearTokens();
      authRepository.dioClient.setAuthToken(null);
      _currentUser = null;
      _sessionSuspendedReason = null;
      setSuccess(null);
    }
  }

  /// Updates onboarding completion flag in SharedPreferences
  Future<void> setHasSeenOnboarding(bool value) async {
    _hasSeenOnboarding = value;
    try {
      final p = prefs ?? await SharedPreferences.getInstance();
      await p.setBool(kHasSeenOnboardingKey, value);
    } catch (_) {}
    notifyListeners();
  }

  /// Clears suspension message after user acknowledges dialog
  void clearSuspendedAlert() {
    _sessionSuspendedReason = null;
    notifyListeners();
  }

  /// Updates cached current user object locally and persists it to SharedPreferences
  void updateCurrentUser(UserModel user) {
    _currentUser = user;
    unawaited(tokenStorage.saveUserJson(jsonEncode(user.toJson())));
    setSuccess(user);
  }

  @override
  void dispose() {
    _alertSubscription?.cancel();
    super.dispose();
  }
}

/// Riverpod provider for AuthViewModel
final authViewModelProvider = ChangeNotifierProvider<AuthViewModel>((ref) {
  final authRepo = ref.watch(authRepositoryProvider);
  final profileRepo = ref.watch(profileRepositoryProvider);
  final tokenStorage = ref.watch(secureTokenStorageProvider);
  final seasonalDecorNotifier = ref.watch(seasonalDecorProvider.notifier);
  final prefs = ref.watch(sharedPreferencesProvider);

  return AuthViewModel(
    authRepository: authRepo,
    profileRepository: profileRepo,
    tokenStorage: tokenStorage,
    seasonalDecorNotifier: seasonalDecorNotifier,
    prefs: prefs,
  );
});
