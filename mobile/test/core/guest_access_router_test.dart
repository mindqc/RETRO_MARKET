import 'package:flutter_test/flutter_test.dart';
import 'package:izithrift/core/router/app_router.dart';
import 'package:izithrift/core/router/app_routes.dart';

void main() {
  group('Guest Browsing Route Allowlist', () {
    test('allows public browsing routes for guest users', () {
      const allowedLocations = [
        '/',
        AppRoutes.home,
        AppRoutes.discover,
        AppRoutes.search,
        AppRoutes.featuredSellers,
        AppRoutes.auctions,
        AppRoutes.profile,
        AppRoutes.settings,
        AppRoutes.login,
        AppRoutes.register,
        AppRoutes.forgotPassword,
        '/products/1',
        '/products/42',
        '/auctions/15',
        '/sellers/7',
        '/sellers/7/reviews',
      ];

      for (final location in allowedLocations) {
        expect(
          AppRouter.isGuestAllowedLocation(location),
          isTrue,
          reason: 'Guest should be allowed to browse $location',
        );
      }
    });

    test('blocks transactional, messaging, bidding management, and seller routes for guests', () {
      const blockedLocations = [
        AppRoutes.messages,
        '/messages/9',
        AppRoutes.cart,
        AppRoutes.checkout,
        '/payments/12',
        AppRoutes.myPurchases,
        '/orders/55',
        '/disputes/8',
        AppRoutes.myAuctions,
        AppRoutes.notifications,
        AppRoutes.sellerHub,
        AppRoutes.sellerCreateListing,
        AppRoutes.sellerListings,
        AppRoutes.sellerAuctions,
        AppRoutes.sellerWallet,
        '/seller/listings/10/edit',
        AppRoutes.editProfile,
        AppRoutes.addresses,
        AppRoutes.addAddress,
        AppRoutes.favorites,
      ];

      for (final location in blockedLocations) {
        expect(
          AppRouter.isGuestAllowedLocation(location),
          isFalse,
          reason: 'Guest should be blocked from $location until authenticated',
        );
      }
    });
  });
}
