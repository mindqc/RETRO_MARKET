<?php

namespace App\Console\Commands;

use App\Models\Auction;
use App\Services\Auction\AuctionLifecycleService;
use Illuminate\Console\Command;

class PruneEndedAuctionsCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'auctions:prune-ended
                            {--days=7 : Số ngày lưu giữ phiên đấu giá đã kết thúc theo múi giờ Asia/Ho_Chi_Minh}';

    /**
     * The console command description.
     */
    protected $description = 'Soft-delete các phiên đấu giá đã kết thúc quá 7 ngày theo múi giờ Asia/Ho_Chi_Minh.';

    public function handle(AuctionLifecycleService $lifecycleService): int
    {
        $days = max(1, (int) $this->option('days') ?: Auction::ENDED_RETENTION_DAYS);
        $result = $lifecycleService->pruneEndedAuctions($days);

        $this->info(sprintf(
            'Đã soft-delete %d phiên đấu giá kết thúc trước %s (Asia/Ho_Chi_Minh).',
            $result['pruned_count'],
            $result['cutoff']
        ));

        return self::SUCCESS;
    }
}
