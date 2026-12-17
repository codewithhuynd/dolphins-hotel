<?php

namespace App\Console\Commands;

use App\Http\Controllers\ProofFileController;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class MoveProofsToPrivateDisk extends Command
{
    protected $signature = 'proofs:make-private {--dry-run : Chỉ liệt kê file sẽ chuyển}';

    protected $description = 'Chuyển ảnh minh chứng cũ từ disk public sang disk riêng tư';

    private const FOLDERS = ['payment_proofs', 'refund_proofs'];

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk(ProofFileController::DISK);
        $moved = 0;

        foreach (self::FOLDERS as $folder) {
            foreach ($public->files($folder) as $path) {
                if ($this->option('dry-run')) {
                    $this->line('Sẽ chuyển: '.$path);
                    $moved++;

                    continue;
                }

                if (! $private->exists($path)) {
                    $private->put($path, $public->get($path));
                }

                if ($private->exists($path) && $private->size($path) === $public->size($path)) {
                    $public->delete($path);
                    $moved++;
                } else {
                    $this->error('Không chuyển được: '.$path);
                }
            }
        }

        $this->info(($this->option('dry-run') ? 'Số file sẽ chuyển: ' : 'Đã chuyển ').$moved.' file sang disk riêng tư.');

        return self::SUCCESS;
    }
}
