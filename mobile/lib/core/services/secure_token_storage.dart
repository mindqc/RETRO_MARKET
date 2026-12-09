import 'dart:async';
import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';

enum AuthSessionAlertType {
  unauthenticated,
  accountSuspended,
}

class AuthSessionAlert {
  final AuthSessionAlertType type;
  final String message;

  const AuthSessionAlert({
    required this.type,
    required this.message,
  });
}

/// SecureTokenStorage manages Sanctum Bearer token and authenticated user credentials.
/// Persists access_token and user JSON to SharedPreferences (backed by localStorage on Flutter Web
/// to survive reloads and external redirects like VNPay without WebCrypto/HTTP localhost key loss),
/// and additionally mirrors credentials to flutter_secure_storage on native mobile platforms.
/// Supports inMemory() constructor for fast and reliable unit/widget testing.
class SecureTokenStorage {
  static const String keyAccessToken = 'access_token';
  static const String keyUserId = 'auth_user_id';
  static const String keyUserRole = 'auth_user_role';
  static const String keyUserEmail = 'auth_user_email';
  static const String keyUserJson = 'auth_user_json';

  final FlutterSecureStorage? _secureStorage;
  final Map<String, String>? _inMemoryStore;
  SharedPreferences? _prefs;

  String? _cachedAccessToken;
  String? _cachedUserJson;
  String? _cachedUserId;
  String? _cachedUserRole;
  String? _cachedUserEmail;

  final StreamController<AuthSessionAlert> _alertController =
      StreamController<AuthSessionAlert>.broadcast();

  SecureTokenStorage({
    FlutterSecureStorage? secureStorage,
    SharedPreferences? prefs,
  })  : _prefs = prefs,
        _secureStorage = kIsWeb
            ? null
            : (secureStorage ??
                const FlutterSecureStorage(
                  aOptions: AndroidOptions(encryptedSharedPreferences: true),
                  iOptions: IOSOptions(
                    accessibility: KeychainAccessibility.first_unlock,
                  ),
                )),
        _inMemoryStore = null {
    if (prefs != null) {
      _loadCacheFromPrefs(prefs);
    }
  }

  /// In-memory storage for test isolation without requiring platform channel mocks
  SecureTokenStorage.inMemory([Map<String, String>? initialData])
      : _secureStorage = null,
        _prefs = null,
        _inMemoryStore = initialData ?? {} {
    _syncCacheFromInMemory();
  }

  /// Synchronously available cached session values (populated via prefs/hydrate/save)
  String? get cachedAccessToken => _cachedAccessToken;
  String? get cachedUserJson => _cachedUserJson;
  int? get cachedUserId =>
      _cachedUserId != null ? int.tryParse(_cachedUserId!) : null;
  String? get cachedUserRole => _cachedUserRole;
  String? get cachedUserEmail => _cachedUserEmail;
  bool get hasCachedToken =>
      _cachedAccessToken != null && _cachedAccessToken!.trim().isNotEmpty;

  /// Stream of session alerts (e.g. 401 unauthenticated, 403 account suspended)
  Stream<AuthSessionAlert> get sessionAlerts => _alertController.stream;

  void _loadCacheFromPrefs(SharedPreferences prefs) {
    final rawToken = prefs.getString(keyAccessToken)?.trim();
    _cachedAccessToken = (rawToken != null && rawToken.isNotEmpty) ? rawToken : null;
    _cachedUserJson = prefs.getString(keyUserJson);
    _cachedUserId = prefs.getString(keyUserId);
    _cachedUserRole = prefs.getString(keyUserRole);
    _cachedUserEmail = prefs.getString(keyUserEmail);
  }

  void _syncCacheFromInMemory() {
    final store = _inMemoryStore;
    if (store == null) return;
    _cachedAccessToken = store[keyAccessToken];
    _cachedUserJson = store[keyUserJson];
    _cachedUserId = store[keyUserId];
    _cachedUserRole = store[keyUserRole];
    _cachedUserEmail = store[keyUserEmail];
  }

  Future<SharedPreferences> _getPrefs() async {
    return _prefs ??= await SharedPreferences.getInstance();
  }

  /// Hydrates in-memory cache from SharedPreferences (and secure storage on mobile)
  /// before app startup navigation begins.
  Future<void> hydrate() async {
    if (_inMemoryStore != null) {
      _syncCacheFromInMemory();
      return;
    }

    try {
      final prefs = await _getPrefs();
      _loadCacheFromPrefs(prefs);

      if (!kIsWeb && _secureStorage != null) {
        final secureToken = await _secureStorage.read(key: keyAccessToken);
        if (secureToken != null && secureToken.isNotEmpty) {
          _cachedAccessToken = secureToken;
          if ((prefs.getString(keyAccessToken) ?? '').isEmpty) {
            await prefs.setString(keyAccessToken, secureToken);
          }
        }
        _cachedUserId ??= await _secureStorage.read(key: keyUserId);
        _cachedUserRole ??= await _secureStorage.read(key: keyUserRole);
        _cachedUserEmail ??= await _secureStorage.read(key: keyUserEmail);
      }
    } catch (_) {
      // Tolerate storage read errors on cold start
    }
  }

  /// Saves authenticated session tokens, profile identifiers, and serialized user JSON
  Future<void> saveTokens({
    required String accessToken,
    required int userId,
    required String role,
    required String email,
    String? userJson,
  }) async {
    final normalizedToken = accessToken.trim();
    if (normalizedToken.isEmpty) {
      await clearTokens();
      return;
    }

    _cachedAccessToken = normalizedToken;
    _cachedUserId = userId.toString();
    _cachedUserRole = role;
    _cachedUserEmail = email;
    if (userJson != null) {
      _cachedUserJson = userJson;
    }

    if (_inMemoryStore != null) {
      _inMemoryStore[keyAccessToken] = normalizedToken;
      _inMemoryStore[keyUserId] = userId.toString();
      _inMemoryStore[keyUserRole] = role;
      _inMemoryStore[keyUserEmail] = email;
      if (userJson != null) {
        _inMemoryStore[keyUserJson] = userJson;
      }
      return;
    }

    // Always persist to SharedPreferences (localStorage on Web, fast startup on mobile)
    final prefs = await _getPrefs();
    await Future.wait([
      prefs.setString(keyAccessToken, normalizedToken),
      prefs.setString(keyUserId, userId.toString()),
      prefs.setString(keyUserRole, role),
      prefs.setString(keyUserEmail, email),
      if (userJson != null) prefs.setString(keyUserJson, userJson),
    ]);

    if (kIsWeb) {
      return;
    }

    // Mirror credentials to hardware-backed secure storage on native mobile
    final storage = _secureStorage;
    if (storage != null) {
      try {
        await Future.wait([
          storage.write(key: keyAccessToken, value: accessToken),
          storage.write(key: keyUserId, value: userId.toString()),
          storage.write(key: keyUserRole, value: role),
          storage.write(key: keyUserEmail, value: email),
        ]);
      } catch (_) {
        // SharedPreferences already holds the persisted session
      }
    }
  }

  /// Persists updated serialized user JSON without modifying the active access token
  Future<void> saveUserJson(String userJson) async {
    _cachedUserJson = userJson;
    if (_inMemoryStore != null) {
      _inMemoryStore[keyUserJson] = userJson;
      return;
    }
    try {
      final prefs = await _getPrefs();
      await prefs.setString(keyUserJson, userJson);
    } catch (_) {
      // Tolerate non-fatal user cache write errors
    }
  }

  void _updateCacheForKey(String key, String? value) {
    switch (key) {
      case keyAccessToken:
        _cachedAccessToken = value;
        break;
      case keyUserJson:
        _cachedUserJson = value;
        break;
      case keyUserId:
        _cachedUserId = value;
        break;
      case keyUserRole:
        _cachedUserRole = value;
        break;
      case keyUserEmail:
        _cachedUserEmail = value;
        break;
    }
  }

  /// Safely reads a value from the active backing store without crashing on decryption/storage errors
  Future<String?> _readValue(String key) async {
    if (_inMemoryStore != null) {
      final value = _inMemoryStore[key];
      _updateCacheForKey(key, value);
      return value;
    }
    try {
      if (kIsWeb || key == keyUserJson) {
        final prefs = await _getPrefs();
        final value = prefs.getString(key);
        _updateCacheForKey(key, value);
        return value;
      }

      final secureValue = await _secureStorage?.read(key: key);
      if (secureValue != null && secureValue.isNotEmpty) {
        _updateCacheForKey(key, secureValue);
        return secureValue;
      }

      final prefs = await _getPrefs();
      final fallbackValue = prefs.getString(key);
      _updateCacheForKey(key, fallbackValue);
      return fallbackValue;
    } catch (_) {
      try {
        final prefs = await _getPrefs();
        final fallbackValue = prefs.getString(key);
        _updateCacheForKey(key, fallbackValue);
        return fallbackValue;
      } catch (_) {
        return null;
      }
    }
  }

  /// Retrieves current Sanctum access token
  Future<String?> getAccessToken() async {
    if (_cachedAccessToken != null && _cachedAccessToken!.isNotEmpty) {
      return _cachedAccessToken;
    }
    return _readValue(keyAccessToken);
  }

  /// Retrieves persisted serialized UserModel JSON
  Future<String?> getUserJson() async {
    if (_cachedUserJson != null && _cachedUserJson!.isNotEmpty) {
      return _cachedUserJson;
    }
    return _readValue(keyUserJson);
  }

  /// Retrieves authenticated user id
  Future<int?> getUserId() async {
    final raw = _cachedUserId ?? await _readValue(keyUserId);
    if (raw == null) return null;
    return int.tryParse(raw);
  }

  /// Retrieves authenticated user role
  Future<String?> getUserRole() async {
    if (_cachedUserRole != null && _cachedUserRole!.isNotEmpty) {
      return _cachedUserRole;
    }
    return _readValue(keyUserRole);
  }

  /// Retrieves authenticated user email
  Future<String?> getUserEmail() async {
    if (_cachedUserEmail != null && _cachedUserEmail!.isNotEmpty) {
      return _cachedUserEmail;
    }
    return _readValue(keyUserEmail);
  }

  /// Checks if valid access token exists
  Future<bool> hasToken() async {
    final token = await getAccessToken();
    return token != null && token.isNotEmpty;
  }

  /// Clears all stored session credentials (logout or session expiry)
  Future<void> clearTokens() async {
    _cachedAccessToken = null;
    _cachedUserJson = null;
    _cachedUserId = null;
    _cachedUserRole = null;
    _cachedUserEmail = null;

    if (_inMemoryStore != null) {
      _inMemoryStore.clear();
      return;
    }

    try {
      final prefs = await _getPrefs();
      await Future.wait([
        prefs.remove(keyAccessToken),
        prefs.remove(keyUserId),
        prefs.remove(keyUserRole),
        prefs.remove(keyUserEmail),
        prefs.remove(keyUserJson),
      ]);
    } catch (_) {
      // Tolerate storage errors when clearing entries
    }

    if (kIsWeb) {
      return;
    }

    final storage = _secureStorage;
    if (storage != null) {
      try {
        await Future.wait([
          storage.delete(key: keyAccessToken),
          storage.delete(key: keyUserId),
          storage.delete(key: keyUserRole),
          storage.delete(key: keyUserEmail),
        ]);
      } catch (_) {
        // Tolerate storage errors when clearing corrupted or unavailable entries
      }
    }
  }

  /// Broadcasts an authentication session alert to subscribers
  void notifySessionAlert(AuthSessionAlert alert) {
    if (!_alertController.isClosed) {
      _alertController.add(alert);
    }
  }

  void dispose() {
    _alertController.close();
  }
}

/// Optional preloaded SharedPreferences provider (overridden in main() before runApp)
final sharedPreferencesProvider = Provider<SharedPreferences?>((ref) => null);

/// Riverpod provider for SecureTokenStorage
final secureTokenStorageProvider = Provider<SecureTokenStorage>((ref) {
  final prefs = ref.watch(sharedPreferencesProvider);
  final storage = SecureTokenStorage(prefs: prefs);
  ref.onDispose(() => storage.dispose());
  return storage;
});
