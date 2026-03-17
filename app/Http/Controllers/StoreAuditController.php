<?php

namespace App\Http\Controllers;

use App\Services\StoreAuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StoreAuditController extends Controller
{
    public function __construct(
        protected StoreAuditService $auditService
    ) {}

    public function index()
    {
        return view('audit.index');
    }

    public function run(Request $request)
    {
        $url = trim((string) $request->input('url', ''));
        if ($url && !preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        $validated = $request->validate([
            'url' => ['required', 'string'],
        ], [
            'url.required' => 'الرجاء إدخال رابط المتجر.',
        ]);
        $validated['url'] = $url;
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw ValidationException::withMessages([
                'url' => ['الرابط المدخل غير صالح.'],
            ]);
        }

        try {
            $maxPages = 8; // عدد الصفحات القصوى التي سيتم فحصها لكل متجر
            $queue = [$url];
            $visited = [];
            $pages = [];

            while (!empty($queue) && count($pages) < $maxPages) {
                $current = array_shift($queue);
                $norm = rtrim($current, '/');
                if (isset($visited[$norm])) {
                    continue;
                }
                $visited[$norm] = true;

                try {
                    $pageReport = $this->auditService->audit($current);
                    $pages[] = $pageReport;

                    $links = $pageReport['content_quality']['sample_internal_links'] ?? [];
                    foreach ($links as $link) {
                        $lnorm = rtrim($link, '/');
                        if (!isset($visited[$lnorm]) && !in_array($lnorm, $queue, true)) {
                            $queue[] = $link;
                        }
                    }
                } catch (\Throwable $e) {
                    // نتجاهل الصفحات التي تفشل ونتابع البقية
                    continue;
                }
            }

            $mainReport = $pages[0] ?? $this->auditService->audit($url);

            return view('audit.report', [
                'report' => $mainReport,
                'siteReport' => [
                    'pages' => $pages,
                ],
            ]);
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'url' => ['حدث خطأ أثناء فحص الموقع. تأكد من الرابط وحاول مرة أخرى.'],
            ]);
        }
    }
}
