import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'app.dart';
import 'core/network/dio_client.dart';
import 'core/router/app_router.dart';
import 'core/services/secure_token_storage.dart';
import 'features/auth/viewmodels/auth_view_model.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  final prefs = await SharedPreferences.getInstance();
  final tokenStorage = SecureTokenStorage(prefs: prefs);
  await tokenStorage.hydrate();

  final container = ProviderContainer(
    overrides: [
      sharedPreferencesProvider.overrideWithValue(prefs),
      secureTokenStorageProvider.overrideWithValue(tokenStorage),
    ],
  );

  // Immediately attach restored Bearer token and hydrate auth state before routing begins
  final dioClient = container.read(dioClientProvider);
  dioClient.setAuthToken(tokenStorage.cachedAccessToken);
  final authVm = container.read(authViewModelProvider);
  await authVm.restoreSession();

  // Bind Auth Gate router to restored AuthViewModel before mounting the widget tree
  AppRouter.configure(authVm);

  runApp(
    UncontrolledProviderScope(
      container: container,
      child: const IzithriftApp(),
    ),
  );
}
