<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\SellerBankAccountResource;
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
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);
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
            'withdrawn_total' => (float) ($summary['withdrawn_total'] ?? 0.0),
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

    /**
     * GET /api/v1/seller/bank-accounts
     */
    public function listBankAccounts(Request $request): JsonResponse
    {
        $accounts = $this->escrowReleaseService->listSellerBankAccounts($request->user());

        return ApiResponse::success(
            SellerBankAccountResource::collection($accounts),
            'Lấy danh sách tài khoản ngân hàng thành công.'
        );
    }

    /**
     * POST /api/v1/seller/bank-accounts
     */
    public function storeBankAccount(Request $request): JsonResponse
    {
        $normalizedAccountNumber = preg_replace('/\s+/', '', (string) $request->input('account_number', ''));
        $request->merge(['account_number' => $normalizedAccountNumber]);

        $validated = $request->validate([
            'bank_code' => ['required', 'string', 'max:30'],
            'bank_name' => ['required', 'string', 'max:120'],
            'account_number' => ['required', 'string', 'regex:/^[0-9]{6,20}$/'],
            'account_holder' => ['required', 'string', 'max:120'],
            'is_default' => ['sometimes', 'boolean'],
        ], [
            'bank_code.required' => 'Vui lòng chọn mã ngân hàng.',
            'bank_name.required' => 'Vui lòng nhập tên ngân hàng.',
            'account_number.required' => 'Vui lòng nhập số tài khoản ngân hàng.',
            'account_number.regex' => 'Số tài khoản ngân hàng phải gồm từ 6 đến 20 chữ số.',
            'account_holder.required' => 'Vui lòng nhập tên chủ tài khoản.',
        ]);

        $account = $this->escrowReleaseService->createSellerBankAccount($request->user(), $validated);

        return ApiResponse::success(
            new SellerBankAccountResource($account),
            'Liên kết tài khoản ngân hàng thành công.',
            201
        );
    }

    /**
     * DELETE /api/v1/seller/bank-accounts/{id}
     */
    public function destroyBankAccount(Request $request, int $id): JsonResponse
    {
        $this->escrowReleaseService->deleteSellerBankAccount($request->user(), $id);

        return ApiResponse::success(
            ['deleted_id' => $id],
            'Đã xóa tài khoản ngân hàng thành công.'
        );
    }

    /**
     * POST /api/v1/seller/wallet/withdraw
     */
    public function withdraw(Request $request): JsonResponse
    {
        $currentAvailable = $this->escrowReleaseService->calculateSellerAvailableBalance((int) $request->user()->id);
        if ($currentAvailable <= 0.00) {
            return ApiResponse::error(
                'Số dư ví đang âm do cấn trừ khiếu nại. Doanh thu từ các đơn hàng tiếp theo sẽ tự động bù trừ khoản này.',
                422,
                [
                    'available_balance' => [
                        'Số dư ví đang âm do cấn trừ khiếu nại. Doanh thu từ các đơn hàng tiếp theo sẽ tự động bù trừ khoản này.',
                    ],
                ]
            );
        }

        $validated = $request->validate([
            'bank_account_id' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'numeric', 'min:10000'],
        ], [
            'bank_account_id.required' => 'Vui lòng chọn tài khoản ngân hàng nhận tiền.',
            'amount.required' => 'Vui lòng nhập số tiền cần rút.',
            'amount.numeric' => 'Số tiền rút phải là định dạng số hợp lệ.',
            'amount.min' => 'Số tiền rút tối thiểu là 10.000đ.',
        ]);

        $result = $this->escrowReleaseService->withdrawToBankAccount(
            $request->user(),
            (int) $validated['bank_account_id'],
            (float) $validated['amount']
        );

        return ApiResponse::success([
            'available_balance' => (float) $result['available_balance'],
            'wallet_balance' => (float) $result['wallet_balance'],
            'withdrawn_amount' => (float) $result['withdrawn_amount'],
            'bank_account' => new SellerBankAccountResource($result['bank_account']),
            'transaction' => new WalletTransactionResource($result['transaction']),
        ], 'Rút tiền về tài khoản ngân hàng thành công.');
    }

    /**
     * GET /api/v1/seller/wallet/stats?period=month|quarter|year
     */
    public function stats(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'period' => ['nullable', 'string', 'in:month,quarter,year'],
        ]);

        $period = (string) ($validated['period'] ?? 'month');
        $stats = $this->escrowReleaseService->getSellerWalletStats($request->user(), $period);

        return ApiResponse::success(
            $stats,
            'Lấy thống kê doanh thu ví người bán thành công.'
        );
    }
}
