<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\WalletTransactionResource;
use App\Services\Escrow\EscrowReleaseService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SellerWalletController extends Controller
{
    public function __construct(
        protected EscrowReleaseService $escrowReleaseService
    ) {}

    /**
     * Get seller wallet summary, current balances, and ledger transaction history (M-SL-08).
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->input('per_page', 15);
        $summary = $this->escrowReleaseService->getSellerWalletSummary($request->user(), $perPage);

        /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator $walletPaginator */
        $walletPaginator = $summary['wallet_transactions'];

        $payload = [
            'wallet_balance' => (float) $summary['wallet_balance'],
            'available_balance' => (float) ($summary['available_balance'] ?? $summary['wallet_balance']),
            'pending_balance' => (float) ($summary['pending_balance'] ?? $summary['escrow_held_balance']),
            'escrow_holding' => (float) ($summary['escrow_holding'] ?? $summary['escrow_held_balance']),
            'escrow_held_balance' => (float) $summary['escrow_held_balance'],
            'completed_orders_count' => (int) $summary['completed_orders_count'],
            'revenue' => (float) ($summary['total_sales'] ?? 0.0),
            'total_sales' => (float) ($summary['total_sales'] ?? 0.0),
            'wallet_transactions' => WalletTransactionResource::collection($walletPaginator->items()),
            'pagination' => [
                'current_page' => $walletPaginator->currentPage(),
                'last_page' => $walletPaginator->lastPage(),
                'per_page' => $walletPaginator->perPage(),
                'total' => $walletPaginator->total(),
            ],
            'recent_escrow_transactions' => $summary['recent_escrow_transactions'],
        ];

        return ApiResponse::success(
            $payload,
            'Lấy thông tin ví và lịch sử số dư thành công.'
        );
    }
}
