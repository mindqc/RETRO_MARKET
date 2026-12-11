<?php

namespace App\Console\Commands;

use App\Services\Escrow\EscrowReleaseService;
use Illuminate\Console\Command;

class AutoReleaseEscrowCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'escrow:auto-release {--days=3 : Số ngày chờ kể từ khi hoàn thành đơn để tự động giải ngân Escrow}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Tự động giải ngân tiền tạm giữ (Escrow) cho các đơn hàng đã hoàn thành quá 3 ngày và không có khiếu nại.';

    public function handle(EscrowReleaseService $escrowReleaseService): int
    {
        $days = max(1, (int) $this->option('days'));
        $result = $escrowReleaseService->autoReleaseCompletedOrdersOlderThan($days);

        $this->info(sprintf(
            'Đã tự động giải ngân Escrow cho %d đơn hàng hoàn thành quá %d ngày (mốc: %s).',
            $result['auto_released_count'],
            $days,
            $result['cutoff']
        ));

        return self::SUCCESS;
    }
}
