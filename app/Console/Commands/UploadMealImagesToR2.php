<?php

namespace App\Console\Commands;

use App\Models\MealModel;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Đẩy ảnh món ăn cũ (public/uploads/meals) lên disk lưu ảnh (Cloudflare R2).
 * Cột image_url giữ nguyên tên file nên không cần sửa dữ liệu trong DB.
 */
class UploadMealImagesToR2 extends Command
{
    protected $signature = 'meals:upload-images
                            {--dry-run : Chỉ liệt kê, không upload}';

    protected $description = 'Upload ảnh món ăn từ public/uploads/meals lên Cloudflare R2';

    public function handle(): int
    {
        $disk = MealModel::imageDisk();
        $dryRun = (bool) $this->option('dry-run');

        $imageNames = MealModel::withTrashed()
            ->whereNotNull('image_url')
            ->where('image_url', '!=', '')
            ->pluck('image_url')
            ->reject(fn ($name) => Str::startsWith($name, ['http://', 'https://']))
            ->unique()
            ->values();

        $uploaded = $skipped = 0;
        $missing = [];

        foreach ($imageNames as $name) {
            $localPath = public_path('uploads/meals/' . $name);

            if (!is_file($localPath)) {
                $missing[] = $name;
                continue;
            }

            $remotePath = MealModel::imagePath($name);

            if ($disk->exists($remotePath)) {
                $skipped++;
                continue;
            }

            if ($dryRun) {
                $this->line("Sẽ upload: {$name}");
                $uploaded++;
                continue;
            }

            $stream = fopen($localPath, 'r');
            try {
                $disk->writeStream($remotePath, $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            $this->info("Đã upload: {$name}");
            $uploaded++;
        }

        $this->newLine();
        $this->info(($dryRun ? 'Sẽ upload' : 'Đã upload') . ": {$uploaded}, đã có sẵn trên R2: {$skipped}, thiếu file local: " . count($missing));

        foreach ($missing as $name) {
            $this->warn("Không tìm thấy file local: {$name}");
        }

        return self::SUCCESS;
    }
}
