<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>فحص المتجر — {{ config('app.name') }}</title>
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
        }
        body { font-family: 'Instrument Sans', system-ui, sans-serif; background: var(--audit-bg); color: var(--audit-text); min-height: 100vh; margin: 0; }
        .container { max-width: 640px; margin: 0 auto; padding: 2rem 1rem; }
        .card { background: var(--audit-surface); border: 1px solid var(--audit-border); border-radius: 12px; padding: 2rem; }
        h1 { font-size: 1.75rem; font-weight: 700; margin: 0 0 0.5rem; }
        .subtitle { color: var(--audit-muted); margin-bottom: 1.5rem; font-size: 0.95rem; }
        .form-group { margin-bottom: 1.25rem; }
        label { display: block; font-weight: 500; margin-bottom: 0.5rem; font-size: 0.9rem; }
        input[type="url"] {
            width: 100%;
            padding: 0.75rem 1rem;
            background: var(--audit-bg);
            border: 1px solid var(--audit-border);
            border-radius: 8px;
            color: var(--audit-text);
            font-size: 1rem;
            box-sizing: border-box;
        }
        input[type="url"]::placeholder { color: var(--audit-muted); }
        input[type="url"]:focus { outline: none; border-color: var(--audit-accent); box-shadow: 0 0 0 3px rgba(88,166,255,0.15); }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: var(--audit-accent);
            color: #fff;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            font-family: inherit;
        }
        .btn:hover { filter: brightness(1.1); }
        .btn:disabled { opacity: 0.6; cursor: not-allowed; }
        .error { color: var(--audit-error); font-size: 0.875rem; margin-top: 0.5rem; }
        .back { color: var(--audit-muted); text-decoration: none; font-size: 0.9rem; margin-bottom: 1rem; display: inline-block; }
        .back:hover { color: var(--audit-accent); }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <h1>فحص متجرك</h1>
            <p class="subtitle">أدخل رابط متجرك وسنفحص الجوانب التقنية، تحسين محركات البحث (SEO)، والأمان وعرض تقرير مفصل.</p>
            <form action="{{ route('audit.run') }}" method="post">
                @csrf
                <div class="form-group">
                    <label for="url">رابط المتجر</label>
                    <input type="url" name="url" id="url" value="{{ old('url') }}" placeholder="https://example.com" required autofocus>
                    @error('url')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="btn">
                    <span>بدء الفحص</span>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                </button>
            </form>
        </div>
    </div>
</body>
</html>
