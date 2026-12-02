<?php

declare(strict_types=1);

namespace App\Services\Export\Renderers;

use App\Support\Export\Report;

interface ReportRenderer
{
    /** محتوای باینری فایل را برمی‌گرداند */
    public function render(Report $report): string;
}
