<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>تقرير الفحص — {{ $report['url'] }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700&display=swap" rel="stylesheet" />
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
    <style>
        :root {
            --audit-bg: #0f1419;
            --audit-surface: #1a2332;
            --audit-border: #2d3a4f;
            --audit-text: #e6edf3;
            --audit-muted: #8b949e;
            --audit-accent: #58a6ff;
            --audit-success: #3fb950;
            --audit-warning: #d29922;
            --audit-error: #f85149;
            --audit-info: #79c0ff;
        }
        body { font-family: 'Instrument Sans', system-ui, sans-serif; background: var(--audit-bg); color: var(--audit-text); min-height: 100vh; margin: 0; }
        .container { max-width: 800px; margin: 0 auto; padding: 2rem 1rem; }
        .card { background: var(--audit-surface); border: 1px solid var(--audit-border); border-radius: 12px; padding: 1.5rem; margin-bottom: 1rem; }
        .back { color: var(--audit-muted); text-decoration: none; font-size: 0.9rem; margin-bottom: 1rem; display: inline-block; }
        .back:hover { color: var(--audit-accent); }
        .header { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem; }
        h1 { font-size: 1.35rem; font-weight: 700; margin: 0; word-break: break-all; }
        .score-ring {
            width: 72px; height: 72px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 1.25rem;
            flex-shrink: 0;
        }
        .score-high { background: rgba(63,185,80,0.2); color: var(--audit-success); border: 2px solid var(--audit-success); }
        .score-mid { background: rgba(210,153,34,0.2); color: var(--audit-warning); border: 2px solid var(--audit-warning); }
        .score-low { background: rgba(248,81,73,0.2); color: var(--audit-error); border: 2px solid var(--audit-error); }
        .meta { color: var(--audit-muted); font-size: 0.85rem; }
        h2 { font-size: 1.1rem; font-weight: 600; margin: 0 0 0.75rem; padding-bottom: 0.5rem; border-bottom: 1px solid var(--audit-border); }
        .section-score { font-size: 0.9rem; color: var(--audit-muted); margin-bottom: 0.75rem; }
        ul { list-style: none; padding: 0; margin: 0; }
        .item { padding: 0.6rem 0; border-bottom: 1px solid rgba(45,58,79,0.6); font-size: 0.9rem; }
        .item:last-child { border-bottom: none; }
        .item-title { font-weight: 500; margin-bottom: 0.25rem; }
        .item-message { color: var(--audit-muted); margin-bottom: 0.2rem; }
        .item-fix { font-size: 0.8rem; color: var(--audit-info); }
        .item-where { font-size: 0.85rem; margin-top: 0.5rem; padding: 0.5rem; background: rgba(88,166,255,0.1); border-right: 3px solid var(--audit-accent); border-radius: 4px; }
        .badge { display: inline-block; padding: 0.15rem 0.5rem; border-radius: 4px; font-size: 0.75rem; font-weight: 500; margin-left: 0.5rem; }
        .badge-error { background: rgba(248,81,73,0.2); color: var(--audit-error); }
        .badge-warning { background: rgba(210,153,34,0.2); color: var(--audit-warning); }
        .badge-info { background: rgba(121,192,255,0.2); color: var(--audit-info); }
        .badge-success { background: rgba(63,185,80,0.2); color: var(--audit-success); }
        .passed .item-title { color: var(--audit-success); }
        .indexability-card { border-color: var(--audit-warning); }
        .robots-preview { margin-top: 1rem; }
        .robots-preview summary { cursor: pointer; color: var(--audit-accent); font-size: 0.9rem; }
        .robots-preview pre { background: var(--audit-bg); padding: 0.75rem; border-radius: 6px; font-size: 0.8rem; overflow-x: auto; white-space: pre-wrap; margin-top: 0.5rem; }
    </style>
</head>
<body>
    <div class="container">
        <a href="{{ route('audit.index') }}" class="back">← فحص رابط آخر</a>

        <div class="card">
            <div class="header">
                <div>
                    <h1>{{ $report['url'] }}</h1>
                    <p class="meta">تم الفحص في {{ \Carbon\Carbon::parse($report['scanned_at'])->locale('ar')->diffForHumans() }}</p>
                </div>
                @php
                    $score = $report['overall_score'];
                    $scoreClass = $score >= 70 ? 'score-high' : ($score >= 40 ? 'score-mid' : 'score-low');
                @endphp
                <div class="score-ring {{ $scoreClass }}">{{ $score }}%</div>
            </div>
            <p class="meta">الدرجة الإجمالية تعتمد على: التقنية، إمكانية الفهرسة، SEO، جودة المحتوى، الأمان، وإمكانية الوصول.</p>
        </div>

        @if(!empty($siteReport['pages']) && count($siteReport['pages']) > 1)
            <div class="card">
                <h2>ملخص صفحات المتجر (أول {{ count($siteReport['pages']) }} صفحات)</h2>
                <p class="meta">تم فحص أكثر من صفحة واحدة داخل المتجر (روابط داخلية من الصفحة الرئيسية).</p>
                <table style="width:100%; border-collapse: collapse; font-size: 0.85rem; margin-top: 0.75rem;">
                    <thead>
                        <tr>
                            <th style="text-align:right; padding:0.5rem; border-bottom:1px solid var(--audit-border);">الرابط</th>
                            <th style="text-align:center; padding:0.5rem; border-bottom:1px solid var(--audit-border);">الدرجة الكلية</th>
                            <th style="text-align:center; padding:0.5rem; border-bottom:1px solid var(--audit-border);">إمكانية الفهرسة</th>
                            <th style="text-align:center; padding:0.5rem; border-bottom:1px solid var(--audit-border);">حالة سريعة</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($siteReport['pages'] as $page)
                            <tr>
                                <td style="padding:0.5rem; border-bottom:1px solid rgba(45,58,79,0.4); word-break:break-all;">
                                    @php $purl = $page['url'] ?? ''; @endphp
                                    @if($purl)
                                        <a href="{{ $purl }}" target="_blank" rel="noopener" style="color:inherit; text-decoration:underline;">
                                            {{ $purl }}
                                        </a>
                                    @endif
                                </td>
                                <td style="padding:0.5rem; text-align:center; border-bottom:1px solid rgba(45,58,79,0.4);">
                                    {{ $page['overall_score'] ?? 0 }}%
                                </td>
                                <td style="padding:0.5rem; text-align:center; border-bottom:1px solid rgba(45,58,79,0.4);">
                                    {{ $page['indexability']['score'] ?? 0 }}%
                                </td>
                                <td style="padding:0.5rem; text-align:center; border-bottom:1px solid rgba(45,58,79,0.4);">
                                    @php
                                        $idxIssues = $page['indexability']['issues'] ?? [];
                                        $hasBlockingIssue = collect($idxIssues)->contains(function($item) {
                                            return ($item['type'] ?? '') === 'error';
                                        });
                                        $firstBlocking = collect($idxIssues)->first(function($item) {
                                            return ($item['type'] ?? '') === 'error';
                                        });
                                    @endphp
                                    @if($hasBlockingIssue)
                                        <span class="badge badge-error">مشاكل تمنع الفهرسة</span>
                                        @if($firstBlocking)
                                            <div class="item-message" style="margin-top:0.25rem; text-align:right;">
                                                {{ $firstBlocking['title'] ?? '' }}
                                            </div>
                                        @endif
                                    @else
                                        <span class="badge badge-success">لا توجد مشاكل مانعة واضحة</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        {{-- Indexability (فهرسة جوجل) --}}
        <div class="card indexability-card">
            <h2>إمكانية الفهرسة في جوجل</h2>
            <p class="section-score">الدرجة: {{ $report['indexability']['score'] ?? 0 }}%</p>
            <p class="meta">مشاكل هنا قد تكون سبب رفض جوجل فهرسة الموقع.</p>
            @include('audit.partials.check-list', ['items' => $report['indexability']['passed'] ?? [], 'type' => 'passed'])
            @include('audit.partials.check-list', ['items' => $report['indexability']['issues'] ?? [], 'type' => 'issues'])
            @if(!empty($report['indexability']['robots_txt_content']))
                <details class="robots-preview">
                    <summary>معاينة robots.txt</summary>
                    <pre>{{ e($report['indexability']['robots_txt_content']) }}</pre>
                </details>
            @endif
        </div>

        {{-- Technical --}}
        <div class="card">
            <h2>الجوانب التقنية</h2>
            <p class="section-score">الدرجة: {{ $report['technical']['score'] }}%</p>
            @if(!empty($report['technical']['response_time_ms']))
                <p class="meta">وقت الاستجابة: {{ $report['technical']['response_time_ms'] }} ms — الحجم: {{ number_format($report['technical']['content_length'] / 1024, 1) }} KB</p>
            @endif
            @include('audit.partials.check-list', ['items' => $report['technical']['passed'] ?? [], 'type' => 'passed'])
            @include('audit.partials.check-list', ['items' => $report['technical']['issues'] ?? [], 'type' => 'issues'])
        </div>

        {{-- SEO --}}
        <div class="card">
            <h2>تحسين محركات البحث (SEO)</h2>
            <p class="section-score">الدرجة: {{ $report['seo']['score'] }}%</p>
            @include('audit.partials.check-list', ['items' => $report['seo']['passed'] ?? [], 'type' => 'passed'])
            @include('audit.partials.check-list', ['items' => $report['seo']['issues'] ?? [], 'type' => 'issues'])
        </div>

        {{-- Content Quality --}}
        <div class="card">
            <h2>جودة المحتوى</h2>
            <p class="section-score">الدرجة: {{ $report['content_quality']['score'] ?? 0 }}%</p>
            @php
                $wc = $report['content_quality']['word_count'] ?? null;
                $ratio = $report['content_quality']['text_to_html_ratio'] ?? null;
                $internal = $report['content_quality']['internal_links'] ?? null;
            @endphp
            @if($wc !== null)
                <p class="meta">عدد الكلمات التقريبي في الصفحة: {{ $wc }} كلمة.</p>
            @endif
            @if($ratio !== null)
                <p class="meta">نسبة النص إلى الكود (تقريبية): {{ $ratio }}%.</p>
            @endif
            @if($internal !== null)
                <p class="meta">عدد الروابط الداخلية التقريبي: {{ $internal }}.</p>
            @endif
            @include('audit.partials.check-list', ['items' => $report['content_quality']['passed'] ?? [], 'type' => 'passed'])
            @include('audit.partials.check-list', ['items' => $report['content_quality']['issues'] ?? [], 'type' => 'issues'])
        </div>

        {{-- Security --}}
        <div class="card">
            <h2>الأمان</h2>
            <p class="section-score">الدرجة: {{ $report['security']['score'] }}%</p>
            @include('audit.partials.check-list', ['items' => $report['security']['passed'] ?? [], 'type' => 'passed'])
            @include('audit.partials.check-list', ['items' => $report['security']['issues'] ?? [], 'type' => 'issues'])
        </div>

        {{-- Accessibility --}}
        <div class="card">
            <h2>إمكانية الوصول</h2>
            <p class="section-score">الدرجة: {{ $report['accessibility']['score'] }}%</p>
            @include('audit.partials.check-list', ['items' => $report['accessibility']['passed'] ?? [], 'type' => 'passed'])
            @include('audit.partials.check-list', ['items' => $report['accessibility']['issues'] ?? [], 'type' => 'issues'])
        </div>
    </div>
</body>
</html>
