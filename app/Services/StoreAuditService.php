<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use DOMDocument;
use DOMXPath;

class StoreAuditService
{
    protected string $url;
    protected ?string $html = null;
    protected ?DOMDocument $dom = null;
    protected array $headers = [];
    protected float $responseTime = 0;
    protected int $statusCode = 0;
    protected int $contentLength = 0;

    public function audit(string $url): array
    {
        $this->url = $this->normalizeUrl($url);

        $technical = $this->runTechnicalChecks();
        $indexability = $this->runIndexabilityChecks();
        $seo = $this->runSeoChecks();
        $contentQuality = $this->runContentQualityChecks();
        $security = $this->runSecurityChecks();
        $accessibility = $this->runAccessibilityChecks();

        $score = $this->calculateScore([
            $technical['score'] ?? 0,
            $indexability['score'] ?? 0,
            $seo['score'] ?? 0,
            $contentQuality['score'] ?? 0,
            $security['score'] ?? 0,
            $accessibility['score'] ?? 0,
        ]);

        return [
            'url' => $this->url,
            'scanned_at' => now()->toIso8601String(),
            'overall_score' => $score,
            'technical' => $technical,
            'indexability' => $indexability,
            'seo' => $seo,
            'content_quality' => $contentQuality,
            'security' => $security,
            'accessibility' => $accessibility,
        ];
    }

    /**
     * تحليل جودة المحتوى (مؤثر قوي على قرار جوجل بالفهرسة).
     */
    protected function runContentQualityChecks(): array
    {
        $issues = [];
        $passed = [];

        if (!$this->dom || !$this->html) {
            return ['score' => 0, 'issues' => [], 'passed' => []];
        }

        $text = strip_tags($this->html);
        $text = preg_replace('/\s+/u', ' ', (string) $text);
        $text = trim((string) $text);
        $wordCount = $text === '' ? 0 : mb_substr_count(" {$text} ", ' ');

        // 1) طول المحتوى (thin content)
        if ($wordCount < 150) {
            $issues[] = [
                'type' => 'warning',
                'title' => 'محتوى ضعيف (Thin Content)',
                'message' => "عدد الكلمات التقريبي: {$wordCount}. هذا أقل من الحد الأدنى الموصى به لصفحة رئيسية/صفحة مهمة.",
                'fix' => 'أضف محتوى نصي مفيد (وصف المتجر، الفئة المستهدفة، المزايا، الأسئلة الشائعة) بحيث لا يقل عن 300–500 كلمة.',
                'where_to_find' => 'قم بمراجعة الصفحة نفسها في الـ CMS أو محرر الصفحات وأضف نصوصًا حقيقية ذات قيمة، وليس نصًا مكرراً أو حشواً.',
            ];
        } elseif ($wordCount < 300) {
            $issues[] = [
                'type' => 'info',
                'title' => 'محتوى متوسط الطول',
                'message' => "عدد الكلمات التقريبي: {$wordCount}. يفضّل زيادته قليلاً لتحسين فرصة الفهرسة والترتيب.",
                'fix' => 'وسّع المحتوى بإضافة أقسام توضح القيمة، آراء العملاء، وضمانات الشراء.',
            ];
        } else {
            $passed[] = [
                'title' => 'طول المحتوى جيد',
                'message' => "عدد الكلمات التقريبي: {$wordCount}.",
            ];
        }

        // 2) نسبة النص إلى الـ HTML (إشارة تقريبية على كثرة الكود أو العناصر الزخرفية)
        $htmlSize = max(1, mb_strlen($this->html));
        $textRatio = round(($wordCount * 5) / $htmlSize * 100, 1); // معامل تقريبي لتحويل الكلمات إلى حجم
        if ($textRatio < 5) {
            $issues[] = [
                'type' => 'info',
                'title' => 'نسبة النص إلى الكود منخفضة',
                'message' => "النسبة التقريبية للنص داخل الصفحة منخفضة ({$textRatio}%). قد يبدو للمحرك أن الصفحة أغلبها تصميم أو سكربتات.",
                'fix' => 'قلل العناصر غير الضرورية في الصفحة وأضف نصوصاً يمكن قراءتها بسهولة بدون سكربتات أو صور.',
            ];
        } else {
            $passed[] = [
                'title' => 'نسبة النص إلى الكود معقولة',
                'message' => "النسبة التقريبية: {$textRatio}%.",
            ];
        }

        // 3) تشابه عنوان الصفحة مع H1 (اتساق موضوع الصفحة)
        $xpath = new DOMXPath($this->dom);
        $title = $this->getTagContent('title') ?? '';
        $h1Node = $xpath->query('//h1')->item(0);
        $h1 = $h1Node instanceof \DOMElement ? trim($h1Node->textContent) : '';

        if ($title && $h1) {
            $normalizedTitle = $this->normalizeForSimilarity($title);
            $normalizedH1 = $this->normalizeForSimilarity($h1);
            similar_text($normalizedTitle, $normalizedH1, $percent);
            $similar = round($percent, 1);

            if ($similar >= 40) {
                $passed[] = [
                    'title' => 'اتساق بين <title> و H1',
                    'message' => "التشابه التقريبي بين العنوان و H1 حوالي {$similar}%.",
                ];
            } else {
                $issues[] = [
                    'type' => 'info',
                    'title' => 'ضعف الاتساق بين عنوان الصفحة و H1',
                    'message' => "التشابه التقريبي بين العنوان و H1 حوالي {$similar}%.",
                    'fix' => 'اجعل العنوان و H1 يدوران حول نفس الفكرة/الكلمات المفتاحية الأساسية مع اختلافات بسيطة.',
                ];
            }
        }

        // 4) الروابط الداخلية والخارجية (اكتشاف العزلة Page Isolation)
        $links = $xpath->query('//a[@href]');
        $internal = 0;
        $external = 0;
        $host = parse_url($this->url, PHP_URL_HOST);
        $scheme = parse_url($this->url, PHP_URL_SCHEME) ?: 'https';
        $internalSamples = [];

        foreach ($links as $link) {
            if (!($link instanceof \DOMElement)) {
                continue;
            }
            $href = trim($link->getAttribute('href'));
            if ($href === '' || strpos($href, 'javascript:') === 0 || strpos($href, '#') === 0) {
                continue;
            }

            // أبسط تمييز بين داخلي/خارجي
            if (str_starts_with($href, 'http')) {
                $linkHost = parse_url($href, PHP_URL_HOST);
                if ($linkHost && $host && $linkHost !== $host) {
                    $external++;
                } else {
                    $internal++;
                    if (count($internalSamples) < 30) {
                        $internalSamples[] = rtrim($href, '/');
                    }
                }
            } else {
                // روابط نسبية نعتبرها داخلية
                $internal++;
                if (count($internalSamples) < 30) {
                    if (str_starts_with($href, '/')) {
                        $internalSamples[] = rtrim($scheme . '://' . $host . $href, '/');
                    } else {
                        $internalSamples[] = rtrim($scheme . '://' . $host . '/' . $href, '/');
                    }
                }
            }
        }

        $internalSamples = array_values(array_unique($internalSamples));

        if ($internal === 0) {
            $issues[] = [
                'type' => 'warning',
                'title' => 'لا توجد روابط داخلية من هذه الصفحة',
                'message' => 'الصفحة معزولة تقريباً داخل موقعك؛ هذا يقلل من احتمالية اكتشاف جوجل لصفحات أخرى.',
                'fix' => 'أضف روابط داخلية إلى فئات، منتجات مهمة، أو مقالات مرتبطة لتحسين الاكتشاف (crawlability).',
            ];
        } else {
            $passed[] = [
                'title' => 'وجود روابط داخلية',
                'message' => "عدد الروابط الداخلية التقريبي: {$internal}.",
            ];
        }

        $score = $this->sectionScore(count($passed), count($passed) + count($issues));

        return [
            'score' => $score,
            'issues' => $issues,
            'passed' => $passed,
            'word_count' => $wordCount,
            'text_to_html_ratio' => $textRatio,
            'internal_links' => $internal,
            'external_links' => $external,
            'sample_internal_links' => $internalSamples,
        ];
    }

    protected function fetch(): bool
    {
        $start = microtime(true);
        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'User-Agent' => 'CommerceScan-Audit/1.0 (+https://commercescan)',
                    'Accept' => 'text/html,application/xhtml+xml',
                    'Accept-Language' => 'ar,en;q=0.9',
                ])
                ->get($this->url);

            $this->responseTime = round((microtime(true) - $start) * 1000);
            $this->statusCode = $response->status();
            $this->headers = $response->headers();
            $this->html = $response->body();
            $this->contentLength = strlen($this->html);

            if ($this->statusCode === 200 && $this->html) {
                $this->dom = new DOMDocument();
                @$this->dom->loadHTML(mb_convert_encoding($this->html, 'HTML-ENTITIES', 'UTF-8'), LIBXML_NOERROR);
                return true;
            }
        } catch (\Exception $e) {
            // Will be reported in technical checks
        }
        return false;
    }

    protected function runTechnicalChecks(): array
    {
        $issues = [];
        $passed = [];
        $fetched = $this->fetch();

        if (!$fetched) {
            $issues[] = [
                'type' => 'error',
                'title' => 'تعذر الوصول للموقع',
                'message' => 'لم يتمكن الفحص من تحميل الصفحة. تحقق من الرابط أو أن الموقع متاح.',
                'fix' => 'تأكد من أن الرابط صحيح وأن الموقع يعمل.',
            ];
            return [
                'score' => 0,
                'issues' => $issues,
                'passed' => [],
            ];
        }

        // HTTP Status
        if ($this->statusCode === 200) {
            $passed[] = ['title' => 'رمز الاستجابة HTTP 200', 'message' => 'الصفحة تعمل بشكل صحيح.'];
        } else {
            $issues[] = [
                'type' => 'error',
                'title' => 'رمز استجابة غير صحيح',
                'message' => "الموقع أرجَع رمز: {$this->statusCode}.",
                'fix' => 'يُفضّل أن تكون الصفحة الرئيسية تعيد 200.',
            ];
        }

        // SSL
        $isHttps = str_starts_with($this->url, 'https://');
        if ($isHttps) {
            $passed[] = ['title' => 'اتصال آمن (HTTPS)', 'message' => 'الموقع يستخدم شهادة SSL.'];
        } else {
            $issues[] = [
                'type' => 'warning',
                'title' => 'عدم استخدام HTTPS',
                'message' => 'الرابط يستخدم HTTP وليس HTTPS.',
                'fix' => 'فعّل شهادة SSL لتحسين الأمان والثقة.',
            ];
        }

        // Response time
        if ($this->responseTime < 2000) {
            $passed[] = ['title' => 'وقت الاستجابة جيد', 'message' => "حوالي {$this->responseTime} ms."];
        } elseif ($this->responseTime < 5000) {
            $issues[] = [
                'type' => 'warning',
                'title' => 'وقت الاستجابة متوسط',
                'message' => "{$this->responseTime} ms. يُفضّل تقليل وقت التحميل.",
                'fix' => 'استخدم CDN، ضغط المحتوى، وتخزيناً مؤقتاً.',
            ];
        } else {
            $issues[] = [
                'type' => 'error',
                'title' => 'وقت استجابة بطيء',
                'message' => "{$this->responseTime} ms.",
                'fix' => 'حسّن أداء السيرفر، الصور، والـ caching.',
            ];
        }

        // Charset
        $charset = $this->getMeta('charset') ?: $this->getMetaContent('content-type');
        if ($charset && (stripos($charset, 'utf-8') !== false || stripos($charset, 'utf8') !== false)) {
            $passed[] = ['title' => 'ترميز UTF-8', 'message' => 'الترميز مضبوط بشكل صحيح.'];
        } elseif (!$charset) {
            $issues[] = [
                'type' => 'warning',
                'title' => 'عدم تحديد ترميز الصفحة',
                'message' => 'لم يُعثر على meta charset.',
                'fix' => 'أضف <meta charset="UTF-8"> في <head>.',
            ];
        }

        // Viewport
        $viewport = $this->getMetaContent('viewport');
        if ($viewport) {
            $passed[] = ['title' => 'Viewport للجوال', 'message' => 'الصفحة مهيأة للعرض على الموبايل.'];
        } else {
            $issues[] = [
                'type' => 'warning',
                'title' => 'عدم وجود viewport',
                'message' => 'قد لا تظهر الصفحة بشكل جيد على الجوال.',
                'fix' => 'أضف: <meta name="viewport" content="width=device-width, initial-scale=1">',
            ];
        }

        // Doctype
        if (preg_match('/<!DOCTYPE\s+/i', $this->html)) {
            $passed[] = ['title' => 'وجود Doctype', 'message' => 'الصفحة تحتوي على Doctype.'];
        } else {
            $issues[] = [
                'type' => 'info',
                'title' => 'عدم وجود Doctype',
                'message' => 'قد يؤثر على وضع التصيير.',
                'fix' => 'استخدم <!DOCTYPE html> في بداية الصفحة.',
            ];
        }

        $score = $this->sectionScore(count($passed), count($passed) + count($issues));
        return [
            'score' => $score,
            'response_time_ms' => $this->responseTime,
            'status_code' => $this->statusCode,
            'content_length' => $this->contentLength,
            'https' => $isHttps,
            'issues' => $issues,
            'passed' => $passed,
        ];
    }

    protected function runSeoChecks(): array
    {
        $issues = [];
        $passed = [];

        if (!$this->dom) {
            return ['score' => 0, 'issues' => [], 'passed' => []];
        }

        $xpath = new DOMXPath($this->dom);

        // Title
        $title = $this->getTagContent('title');
        if ($title) {
            $len = mb_strlen($title);
            if ($len >= 30 && $len <= 60) {
                $passed[] = ['title' => 'عنوان الصفحة مناسب', 'message' => "الطول: {$len} حرف."];
            } elseif ($len > 0) {
                $issues[] = [
                    'type' => $len < 30 ? 'warning' : 'info',
                    'title' => 'طول عنوان الصفحة',
                    'message' => "الطول الحالي: {$len}. المُوصى به: 30–60 حرفاً.",
                    'fix' => 'عدّل <title> ليكون وصفياً وبالطول المناسب.',
                ];
            }
        } else {
            $issues[] = [
                'type' => 'error',
                'title' => 'عدم وجود عنوان الصفحة',
                'message' => 'عنوان <title> مفقود.',
                'fix' => 'أضف <title> فريد ووصفي في <head>.',
            ];
        }

        // Meta description
        $desc = $this->getMetaContent('description');
        if ($desc) {
            $len = mb_strlen($desc);
            if ($len >= 120 && $len <= 160) {
                $passed[] = ['title' => 'الوصف التعريفي مناسب', 'message' => "الطول: {$len} حرف."];
            } else {
                $issues[] = [
                    'type' => 'info',
                    'title' => 'طول الوصف التعريفي',
                    'message' => "الطول: {$len}. المُوصى به: 120–160 حرفاً.",
                    'fix' => 'عدّل meta name="description".',
                ];
            }
        } else {
            $issues[] = [
                'type' => 'warning',
                'title' => 'عدم وجود وصف تعريفي',
                'message' => 'meta description مفقود.',
                'fix' => 'أضف meta name="description" content="...".',
            ];
        }

        // H1
        $h1s = $xpath->query('//h1');
        $h1Count = $h1s->length;
        if ($h1Count === 1) {
            $passed[] = ['title' => 'عنوان H1 واحد', 'message' => 'مناسب لمحركات البحث.'];
        } elseif ($h1Count === 0) {
            $issues[] = [
                'type' => 'warning',
                'title' => 'عدم وجود H1',
                'message' => 'الصفحة لا تحتوي على عنوان H1.',
                'fix' => 'أضف عنواناً رئيسياً واحداً <h1>.',
            ];
        } else {
            $issues[] = [
                'type' => 'info',
                'title' => 'أكثر من H1',
                'message' => "عدد عناوين H1: {$h1Count}. يُفضّل واحد فقط.",
                'fix' => 'استخدم h1 واحداً رئيسياً وباقي العناوين h2–h6.',
            ];
        }

        // Open Graph
        $ogTitle = $this->getMetaContent('og:title', 'property');
        $ogDesc = $this->getMetaContent('og:description', 'property');
        $ogImage = $this->getMetaContent('og:image', 'property');
        if ($ogTitle && $ogDesc) {
            $passed[] = ['title' => 'Open Graph أساسي', 'message' => 'og:title و og:description موجودان.'];
        } else {
            $issues[] = [
                'type' => 'info',
                'title' => 'Open Graph ناقص',
                'message' => 'مفيد لمشاركة الرابط على الشبكات الاجتماعية.',
                'fix' => 'أضف meta property="og:title", og:description، و og:image.',
            ];
        }

        // Canonical
        $canonical = $this->getMetaContent('canonical', 'rel', 'link');
        if ($canonical) {
            $passed[] = ['title' => 'رابط Canonical', 'message' => 'يحدد الصفحة المعتمدة للمحتوى.'];
        }

        // Robots
        $robots = $this->getMetaContent('robots');
        if ($robots && stripos($robots, 'noindex') !== false) {
            $issues[] = [
                'type' => 'warning',
                'title' => 'noindex مفعّل',
                'message' => 'الصفحة قد لا تُفهرس في محركات البحث.',
                'fix' => 'أزل noindex إن كانت الصفحة مخصصة للظهور في البحث.',
            ];
        }

        // Images without alt
        $images = $xpath->query('//img');
        $missingAlt = 0;
        foreach ($images as $img) {
            if ($img instanceof \DOMElement && (!$img->getAttribute('alt') || trim($img->getAttribute('alt')) === '')) {
                $missingAlt++;
            }
        }
        if ($images->length > 0 && $missingAlt === 0) {
            $passed[] = ['title' => 'جميع الصور لديها alt', 'message' => "عدد الصور: {$images->length}."];
        } elseif ($missingAlt > 0) {
            $issues[] = [
                'type' => 'warning',
                'title' => 'صور بدون نص بديل',
                'message' => "{$missingAlt} من {$images->length} صورة بدون خاصية alt.",
                'fix' => 'أضف alt وصفية لجميع الصور.',
            ];
        }

        // Lang attribute
        $htmlNode = $xpath->query('//html')->item(0);
        $lang = ($htmlNode instanceof \DOMElement) ? $htmlNode->getAttribute('lang') : '';
        if ($lang) {
            $passed[] = ['title' => 'لغة الصفحة محددة', 'message' => "lang=\"{$lang}\"."];
        } else {
            $issues[] = [
                'type' => 'info',
                'title' => 'لغة الصفحة غير محددة',
                'message' => 'لم يُعثر على lang في <html>.',
                'fix' => 'أضف lang="ar" أو lang="en" حسب لغة الصفحة.',
            ];
        }

        // Structured data
        $jsonLd = $xpath->query('//script[@type="application/ld+json"]');
        if ($jsonLd->length > 0) {
            $passed[] = ['title' => 'بيانات منظمة (JSON-LD)', 'message' => "عدد الكتل: {$jsonLd->length}."];
        }

        $score = $this->sectionScore(count($passed), count($passed) + count($issues));
        return [
            'score' => $score,
            'title' => $title ?? null,
            'meta_description_length' => $desc ? mb_strlen($desc) : 0,
            'h1_count' => $h1Count,
            'images_count' => $images->length,
            'images_missing_alt' => $missingAlt,
            'issues' => $issues,
            'passed' => $passed,
        ];
    }

    protected function runSecurityChecks(): array
    {
        $issues = [];
        $passed = [];

        if (!$this->headers) {
            return ['score' => 50, 'issues' => [], 'passed' => []];
        }

        $securityHeaders = [
            'X-Frame-Options' => 'يقي من هجمات clickjacking.',
            'X-Content-Type-Options' => 'يمنع MIME sniffing.',
            'Strict-Transport-Security' => 'يفرض استخدام HTTPS.',
            'Content-Security-Policy' => 'يحدد مصادر المحتوى المسموح بها.',
            'X-XSS-Protection' => 'حماية إضافية من XSS (مهمة في المتصفحات القديمة).',
        ];

        foreach ($securityHeaders as $header => $desc) {
            $value = $this->getHeader($header);
            if ($value) {
                $passed[] = ['title' => $header, 'message' => $desc];
            } else {
                $issues[] = [
                    'type' => 'info',
                    'title' => "رأس أمان مفقود: {$header}",
                    'message' => $desc,
                    'fix' => "أضف رأس الاستجابة: {$header} في إعدادات السيرفر أو التطبيق.",
                ];
            }
        }

        $score = $this->sectionScore(count($passed), count($securityHeaders));
        return [
            'score' => $score,
            'issues' => $issues,
            'passed' => $passed,
        ];
    }

    /**
     * فحص إمكانية الفهرسة في جوجل — يوضح المشاكل التي تمنع محركات البحث من فهرسة الموقع.
     */
    protected function runIndexabilityChecks(): array
    {
        $issues = [];
        $passed = [];

        // 1) رمز الاستجابة — يجب أن يكون 200
        if ($this->statusCode !== 200) {
            $issues[] = [
                'type' => 'error',
                'title' => 'الصفحة لا تعيد رمز 200',
                'message' => "الموقع يعيد رمز HTTP {$this->statusCode}. جوجل لا يفهرس عادةً صفحات الخطأ أو إعادة التوجيه الدائمة.",
                'fix' => 'تأكد أن الصفحة الرئيسية (والصفحات المهمة) تعيد 200 OK.',
            ];
        } else {
            $passed[] = ['title' => 'رمز الاستجابة 200', 'message' => 'الصفحة قابلة للعرض من قبل المحركات.'];
        }

        // 2) إعادة التوجيه (301/302) — إن كان المستخدم أدخل رابطاً يوجّه لآخر
        if ($this->statusCode >= 301 && $this->statusCode <= 308) {
            $issues[] = [
                'type' => 'warning',
                'title' => 'الصفحة تعيد توجيهاً',
                'message' => "رمز {$this->statusCode}. قد تفهرس جوجل الصفحة الهدف وليس هذا الرابط.",
                'fix' => 'استخدم الرابط النهائي للصفحة في Sitemap وروابط الموقع.',
            ];
        }

        // 3) رأس X-Robots-Tag (noindex)
        $xRobots = $this->getHeader('X-Robots-Tag');
        if ($xRobots && preg_match('/noindex/i', $xRobots)) {
            $issues[] = [
                'type' => 'error',
                'title' => 'رأس X-Robots-Tag يمنع الفهرسة',
                'message' => "السيرفر يرسل: X-Robots-Tag: {$xRobots}. هذا يمنع جوجل من فهرسة الصفحة.",
                'fix' => 'أزل noindex من رأس X-Robots-Tag في إعدادات السيرفر أو التطبيق (مثلاً في .htaccess أو Nginx أو كود التطبيق).',
            ];
        } elseif ($xRobots) {
            $passed[] = ['title' => 'رأس X-Robots-Tag', 'message' => "القيمة الحالية لا تمنع الفهرسة: {$xRobots}."];
        } else {
            $passed[] = ['title' => 'لا يوجد X-Robots-Tag يمنع الفهرسة', 'message' => 'لم يُرسل رأس noindex من السيرفر.'];
        }

        // 4) meta robots في HTML
        $metaRobots = $this->getMetaContent('robots');
        if ($metaRobots && preg_match('/noindex/i', $metaRobots)) {
            $issues[] = [
                'type' => 'error',
                'title' => 'وسم meta robots يمنع الفهرسة',
                'message' => "الصفحة تحتوي على: content=\"{$metaRobots}\". noindex يمنع جوجل من إضافة الصفحة إلى الفهرس.",
                'fix' => 'احذف أو عدّل <meta name="robots" content="..."> وأزل noindex إن أردت فهرسة الصفحة.',
            ];
        } elseif ($metaRobots) {
            $passed[] = ['title' => 'وسم meta robots', 'message' => "القيمة لا تحتوي noindex: {$metaRobots}."];
        } else {
            $passed[] = ['title' => 'لا يوجد meta robots يمنع الفهرسة', 'message' => 'لم يُعثر على noindex في وسوم meta.'];
        }

        // 5) robots.txt — هل المسار مُمنوع لـ Googlebot؟
        $robotsTxtResult = $this->checkRobotsTxtBlocksUrl();
        if ($robotsTxtResult['blocked']) {
            $issues[] = [
                'type' => 'error',
                'title' => 'ملف robots.txt يمنع جوجل من الزحف لهذه الصفحة',
                'message' => $robotsTxtResult['message'],
                'fix' => 'عدّل ملف robots.txt على السيرفر: أزل أو عدّل سطر Disallow الذي يطابق مسار هذه الصفحة (مثلاً لا تستخدم Disallow: / للصفحة الرئيسية).',
            ];
        } else {
            $passed[] = [
                'title' => 'robots.txt لا يمنع هذه الصفحة',
                'message' => $robotsTxtResult['message'],
            ];
        }

        // 6) canonical يشير لصفحة أخرى (قد يكون مقصوداً لعدم فهرسة هذه النسخة)
        $canonical = $this->getMetaContent('canonical', 'rel', 'link');
        if ($canonical) {
            $currentPath = parse_url($this->url, PHP_URL_PATH);
            $canonicalPath = parse_url($canonical, PHP_URL_PATH);
            $currentPath = ($currentPath === '' || $currentPath === null) ? '/' : '/' . ltrim($currentPath, '/');
            $canonicalPath = ($canonicalPath === '' || $canonicalPath === null) ? '/' : '/' . ltrim($canonicalPath, '/');
            $currentPathNorm = rtrim($currentPath, '/') ?: '/';
            $canonicalPathNorm = rtrim($canonicalPath, '/') ?: '/';
            $currentHost = parse_url($this->url, PHP_URL_HOST);
            $canonicalHost = parse_url($canonical, PHP_URL_HOST);
            $samePage = ($canonicalPathNorm === $currentPathNorm) && ($canonicalHost === $currentHost);
            if (!$samePage) {
                $issues[] = [
                    'type' => 'warning',
                    'title' => 'رابط canonical يشير لصفحة أخرى',
                    'message' => "الصفحة تحدد canonical مختلفاً: {$canonical}. جوجل قد يفهرس الرابط المحدد وليس هذا.",
                    'fix' => 'إن كانت هذه الصفحة هي المطلوب فهرستها، اجعل canonical يشير لنفس الرابط أو أزل الوسم.',
                    'where_to_find' => 'أين تجد الوسم: في مصدر الصفحة (زر يمين الماوس ← عرض مصدر الصفحة) ابحث عن: link rel="canonical". غالباً يكون داخل قسم <head>. إن كان الموقع على ووردبريس أو منصة جاهزة فابحث في: إعدادات SEO أو قالب الموقع (Theme) أو إضافة/بلجن SEO (مثل Yoast أو Rank Math).',
                ];
            } else {
                $passed[] = ['title' => 'رابط canonical صحيح', 'message' => 'يشير لنفس الصفحة أو لنطاقك.'];
            }
        }

        // 7) التأكد من عدم وجود 410 Gone أو 404
        if ($this->statusCode === 404) {
            $issues[] = [
                'type' => 'error',
                'title' => 'الصفحة غير موجودة (404)',
                'message' => 'جوجل لا يفهرس صفحات 404.',
                'fix' => 'صحّح الرابط أو أعد توجيه 404 إلى صفحة محتوى حقيقية إن لزم.',
            ];
        }
        if ($this->statusCode === 410) {
            $issues[] = [
                'type' => 'error',
                'title' => 'الصفحة محذوفة نهائياً (410)',
                'message' => 'جوجل يزيل الصفحات 410 من الفهرس.',
                'fix' => 'إن أردت إعادة الفهرسة، أعد الصفحة وأرجع 200 بدلاً من 410.',
            ];
        }

        $total = count($passed) + count($issues);
        $score = $total > 0 ? (int) round(100 * count($passed) / $total) : 100;
        return [
            'score' => $score,
            'issues' => $issues,
            'passed' => $passed,
            'robots_txt_content' => $robotsTxtResult['raw_preview'] ?? null,
        ];
    }

    /**
     * يتحقق مما إذا كان robots.txt يمنع Googlebot من زحف الرابط الحالي.
     */
    protected function checkRobotsTxtBlocksUrl(): array
    {
        $parsed = parse_url($this->url);
        $origin = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '');
        $path = $parsed['path'] ?? '/';
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }
        $path = rtrim($path, '/') ?: '/';

        $robotsUrl = $origin . '/robots.txt';
        try {
            $response = Http::timeout(10)
                ->withHeaders(['User-Agent' => 'CommerceScan-Audit/1.0'])
                ->get($robotsUrl);
        } catch (\Exception $e) {
            return [
                'blocked' => false,
                'message' => 'لم يتم تحميل robots.txt (قد يكون الملف غير موجود أو السيرفر رفض الطلب).',
                'raw_preview' => null,
            ];
        }

        if ($response->status() !== 200) {
            return [
                'blocked' => false,
                'message' => 'ملف robots.txt غير متوفر أو يعيد خطأ.',
                'raw_preview' => null,
            ];
        }

        $body = $response->body();
        $rawPreview = mb_substr($body, 0, 500);
        $disallowPaths = $this->parseRobotsTxtDisallow($body, ['Googlebot', '*']);

        foreach ($disallowPaths as $disallow) {
            $rule = rtrim($disallow, '/') ?: '/';
            if ($rule === '/') {
                return [
                    'blocked' => true,
                    'message' => 'ملف robots.txt يحتوي على Disallow: / مما يمنع جوجل من زحف كامل الموقع بما فيه هذه الصفحة.',
                    'raw_preview' => $rawPreview,
                ];
            }
            if (str_starts_with($path, $rule) || $path === $rule . '/') {
                return [
                    'blocked' => true,
                    'message' => "قاعدة Disallow في robots.txt تطابق مسار هذه الصفحة ({$path}). القاعدة: Disallow: {$disallow}",
                    'raw_preview' => $rawPreview,
                ];
            }
        }

        return [
            'blocked' => false,
            'message' => 'لم تُعثر على قاعدة Disallow تمنع هذا المسار. محتوى robots.txt تم فحصه لـ Googlebot و *.',
            'raw_preview' => $rawPreview,
        ];
    }

    /**
     * يستخرج قيم Disallow من robots.txt للمستخدمين المحددين (مثلاً Googlebot و *).
     */
    protected function parseRobotsTxtDisallow(string $body, array $userAgents): array
    {
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $lines = explode("\n", $body);
        $disallowPaths = [];
        $currentAgents = [];
        $allowedAgents = array_map('strtolower', $userAgents);

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (preg_match('/^User-Agent:\s*(.+)$/i', $line, $m)) {
                $currentAgents = [strtolower(trim($m[1]))];
                continue;
            }
            if (preg_match('/^Disallow:\s*(.*)$/i', $line, $m)) {
                $path = trim($m[1]);
                if ($path === '') continue; // Disallow فارغ = السماح للجميع حسب جوجل
                $path = '/' . ltrim($path, '/');
                foreach ($currentAgents as $agent) {
                    if ($agent === '*' || in_array($agent, $allowedAgents, true)) {
                        $disallowPaths[] = $path;
                        break;
                    }
                }
            }
        }

        return $disallowPaths;
    }

    protected function runAccessibilityChecks(): array
    {
        $issues = [];
        $passed = [];

        if (!$this->dom) {
            return ['score' => 0, 'issues' => [], 'passed' => []];
        }

        $xpath = new DOMXPath($this->dom);

        // Form labels
        $inputs = $xpath->query('//input[@type="text"] | //input[@type="email"] | //input[@type="password"] | //textarea');
        $inputsWithoutLabel = 0;
        foreach ($inputs as $input) {
            if (!($input instanceof \DOMElement)) {
                continue;
            }
            $id = $input->getAttribute('id');
            $ariaLabel = $input->getAttribute('aria-label');
            $hasLabel = $id && $xpath->query("//label[@for='{$id}']")->length > 0;
            if (!$hasLabel && !$ariaLabel) {
                $inputsWithoutLabel++;
            }
        }
        if ($inputs->length > 0) {
            if ($inputsWithoutLabel === 0) {
                $passed[] = ['title' => 'حقول النماذج مرتبطة بتسميات', 'message' => 'يساعد قارئات الشاشة.'];
            } else {
                $issues[] = [
                    'type' => 'info',
                    'title' => 'حقول بدون تسمية',
                    'message' => "{$inputsWithoutLabel} حقل قد يفتقد label أو aria-label.",
                    'fix' => 'اربط كل حقل بـ <label for="..."> أو aria-label.',
                ];
            }
        }

        // Skip link / focus
        if (str_contains($this->html, 'skip') || str_contains($this->html, 'skip-link')) {
            $passed[] = ['title' => 'رابط تخطي محتمل', 'message' => 'مفيد للتنقل باللوحة.'];
        }

        // Heading hierarchy
        $headings = $xpath->query('//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6]');
        $levels = [];
        foreach ($headings as $h) {
            $levels[] = (int) substr($h->nodeName, 1);
        }
        $prev = 0;
        $skip = false;
        foreach ($levels as $l) {
            if ($l > $prev + 1 && $prev > 0) {
                $skip = true;
                break;
            }
            $prev = $l;
        }
        if (!$skip && count($levels) > 0) {
            $passed[] = ['title' => 'تسلسل العناوين منطقي', 'message' => 'من H1 إلى H6 بدون قفز.'];
        } elseif ($skip) {
            $issues[] = [
                'type' => 'info',
                'title' => 'تسلسل العناوين',
                'message' => 'يوجد قفز في مستويات العناوين (مثلاً من H2 إلى H4).',
                'fix' => 'استخدم التسلسل H1 ثم H2 ثم H3...',
            ];
        }

        $score = $this->sectionScore(count($passed), count($passed) + count($issues));
        return [
            'score' => $score,
            'issues' => $issues,
            'passed' => $passed,
        ];
    }

    protected function getMeta(string $name): ?string
    {
        if (preg_match('/<meta\s+charset\s*=\s*["\']?([^"\'>\s]+)/i', $this->html, $m)) {
            return $m[1];
        }
        return null;
    }

    protected function getMetaContent(string $name, string $attr = 'name', string $tag = 'meta'): ?string
    {
        if (!$this->dom) {
            return null;
        }
        $xpath = new DOMXPath($this->dom);
        if ($tag === 'meta') {
            $attrName = $attr === 'property' ? 'property' : 'name';
            $nodes = $xpath->query("//meta[@{$attrName}='{$name}']");
        } else {
            $nodes = $xpath->query("//link[@rel='{$name}']");
        }
        $node = $nodes->item(0);
        if ($node instanceof \DOMElement) {
            return $node->getAttribute('content') ?: $node->getAttribute('href');
        }
        return null;
    }

    /**
     * تبسيط نص للمقارنة (إزالة علامات الترقيم وتحويله لصيغة موحّدة).
     */
    protected function normalizeForSimilarity(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        // إزالة أي شيء ليس حرفاً أو رقماً أو مسافة
        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);
        $text = preg_replace('/\s+/u', ' ', (string) $text);
        return trim((string) $text);
    }

    protected function getTagContent(string $tag): ?string
    {
        if (!$this->dom) {
            return null;
        }
        $nodes = (new DOMXPath($this->dom))->query("//{$tag}");
        $node = $nodes->item(0);
        return $node ? trim($node->textContent) : null;
    }

    protected function getHeader(string $name): ?string
    {
        $name = strtolower($name);
        foreach ($this->headers as $key => $values) {
            if (strtolower($key) === $name && !empty($values)) {
                return is_array($values) ? $values[0] : $values;
            }
        }
        return null;
    }

    protected function normalizeUrl(string $url): string
    {
        $url = trim($url);
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        return rtrim($url, '/') ?: $url;
    }

    protected function sectionScore(int $passed, int $total): int
    {
        if ($total === 0) {
            return 100;
        }
        return (int) round(100 * $passed / $total);
    }

    protected function calculateScore(array $scores): int
    {
        if (empty($scores)) {
            return 0;
        }
        return (int) round(array_sum($scores) / count($scores));
    }
}
