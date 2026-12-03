@php
    $frameworkVersion = class_exists(\Composer\InstalledVersions::class)
        && \Composer\InstalledVersions::isInstalled('ugarit/framework')
            ? ltrim((string) \Composer\InstalledVersions::getPrettyVersion('ugarit/framework'), 'v')
            : \Heritage\Foundation\Application::VERSION;

    if (str_starts_with($frameworkVersion, 'dev-') || $frameworkVersion === '') {
        $frameworkVersion = \Heritage\Foundation\Application::VERSION;
    }
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>أوغاريت — إطار عمل عربي مستقل لتطوير تطبيقات الويب</title>

    <style>
        :root {
            --color-mist: #F5F5F5;
            --color-white: #FFFFFF;
            --color-ink: #16211C;
            --color-graphite: #333333;
            --color-muted: #666666;
            --color-green: #14A800;
            --color-green-hover: #118C00;
            --color-green-wash: #EAF6E8;
            --color-border: #E5E7EB;
            --radius-md: 10px;
            --radius-lg: 16px;
            --font-family: 'IBM Plex Sans Arabic', 'IBM Plex Sans', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            --font-mono: 'IBM Plex Mono', ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background-color: var(--color-mist);
            color: var(--color-graphite);
            font-family: var(--font-family);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            line-height: 1.7;
            -webkit-font-smoothing: antialiased;
        }

        .container {
            width: 100%;
            max-width: 960px;
            margin: 0 auto;
            padding: 2.5rem 1.5rem;
        }

        header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
            margin-bottom: 2.5rem;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 0.875rem;
            text-decoration: none;
        }

        .brand-icon {
            width: 44px;
            height: 44px;
            background-color: var(--color-green-wash);
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--color-green);
            font-weight: 700;
            font-size: 1.375rem;
            border: 1px solid rgba(20, 168, 0, 0.2);
        }

        .brand-name {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--color-ink);
        }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.35rem 0.85rem;
            background-color: var(--color-green-wash);
            color: var(--color-green);
            border-radius: 9999px;
            font-size: 0.8125rem;
            font-weight: 600;
            border: 1px solid rgba(20, 168, 0, 0.25);
        }

        .hero {
            background: var(--color-white);
            border: 1px solid var(--color-border);
            border-radius: var(--radius-lg);
            padding: 3rem 2.5rem;
            box-shadow: 0 4px 20px -2px rgba(22, 33, 28, 0.05);
            margin-bottom: 2rem;
            text-align: center;
        }

        .hero h1 {
            color: var(--color-ink);
            font-size: 2.25rem;
            font-weight: 700;
            margin-bottom: 1rem;
            line-height: 1.3;
        }

        .hero p {
            color: var(--color-graphite);
            font-size: 1.125rem;
            max-width: 680px;
            margin: 0 auto 1.75rem auto;
        }

        .terminal-box {
            background: #111814;
            color: #A3E635;
            font-family: var(--font-mono);
            padding: 0.85rem 1.25rem;
            border-radius: var(--radius-md);
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            direction: ltr;
            font-size: 0.9375rem;
            user-select: all;
            box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.3);
        }

        .terminal-prompt {
            color: #65A30D;
            user-select: none;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 1.25rem;
            margin-bottom: 2rem;
        }

        .card {
            background: var(--color-white);
            border: 1px solid var(--color-border);
            border-radius: var(--radius-md);
            padding: 1.5rem;
            transition: all 0.2s ease;
            text-decoration: none;
            color: inherit;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .card:hover {
            border-color: var(--color-green);
            transform: translateY(-2px);
            box-shadow: 0 8px 16px -4px rgba(20, 168, 0, 0.1);
        }

        .card-header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 0.75rem;
        }

        .card-icon {
            width: 38px;
            height: 38px;
            background: var(--color-green-wash);
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--color-green);
            flex-shrink: 0;
        }

        .card-title {
            color: var(--color-ink);
            font-size: 1.0625rem;
            font-weight: 600;
        }

        .card-desc {
            color: var(--color-muted);
            font-size: 0.9rem;
            line-height: 1.65;
        }

        footer {
            border-top: 1px solid var(--color-border);
            padding: 1.5rem 0;
            color: var(--color-muted);
            font-size: 0.875rem;
            background: var(--color-white);
        }

        .footer-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .author-handle {
            display: inline-flex;
            align-items: center;
            padding: 0.15rem 0.55rem;
            margin-inline-start: 0.35rem;
            background-color: var(--color-green-wash);
            color: var(--color-green);
            border-radius: 6px;
            font-family: var(--font-mono);
            font-size: 0.8125rem;
            font-weight: 600;
            direction: ltr;
            text-decoration: none;
            transition: background-color 0.2s ease, color 0.2s ease;
        }

        .author-handle:hover {
            background-color: var(--color-green);
            color: var(--color-white);
        }

        .footer-badge {
            color: var(--color-graphite);
            font-size: 0.8125rem;
            font-weight: 500;
        }

        .version-num {
            font-family: var(--font-mono);
            color: var(--color-green);
            font-weight: 600;
            direction: ltr;
            display: inline-block;
        }

        @media (max-width: 640px) {
            .hero {
                padding: 2rem 1.25rem;
            }
            .hero h1 {
                font-size: 1.75rem;
            }
            .footer-content {
                flex-direction: column;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <a href="/" class="brand">
                <div class="brand-icon" aria-hidden="true">أ</div>
                <div class="brand-name">أوغاريت</div>
            </a>
            <span class="badge">
                <span>النواة الرسمية</span>
                <span aria-hidden="true">•</span>
                <span>الإصدار <span class="version-num">{{ $frameworkVersion }}</span></span>
            </span>
        </header>

        <main>
            <div class="hero">
                <h1>إطار أوغاريت لتطوير تطبيقات الويب</h1>
                <p>
                    بيئة عمل عربية مستقلة وعالية الأداء مبنية للمطورين المحترفين، بنظام تصميم متزن ومعمارية معتمدة وموجهة بالكامل.
                </p>
                <div class="terminal-box" title="أمر تشغيل بيئة التطوير المحلية">
                    <span class="terminal-prompt">$</span>
                    <span>php scribe dev</span>
                </div>
            </div>

            <div class="grid">
                <div class="card">
                    <div>
                        <div class="card-header">
                            <div class="card-icon" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="4 17 10 11 4 5"/>
                                    <line x1="12" x2="20" y1="19" y2="19"/>
                                </svg>
                            </div>
                            <div class="card-title">محرك سطر الأوامر</div>
                        </div>
                        <div class="card-desc">
                            محرك أوامر قوي ومتكامل لإدارة التطبيقات وتوليد المكونات المعمارية وتشغيل خوادم التطوير.
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div>
                        <div class="card-header">
                            <div class="card-icon" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/>
                                    <path d="m9 12 2 2 4-4"/>
                                </svg>
                            </div>
                            <div class="card-title">منظومة الاختبارات</div>
                        </div>
                        <div class="card-desc">
                            بيئة اختبارات مدمجة ومجهزة مسبقاً لضمان جودة الشيفرة البرمجية وسلامة السلوك المعماري.
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div>
                        <div class="card-header">
                            <div class="card-icon" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <polygon points="12 2 2 7 12 12 22 7 12 2"/>
                                    <polyline points="2 17 12 22 22 17"/>
                                    <polyline points="2 12 12 17 22 12"/>
                                </svg>
                            </div>
                            <div class="card-title">معمارية الأرتيفاكت</div>
                        </div>
                        <div class="card-desc">
                            فصل كامل لمجالات الأعمال وسلسلة التدفق المعماري بين القدرات، التدفقات، والمستودعات.
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <footer>
        <div class="container" style="padding-top: 0; padding-bottom: 0;">
            <div class="footer-content">
                <div>
                    رؤية وتطوير: <strong>معاذ أبو عودة</strong>
                    <a href="https://github.com/muathrabuouda" target="_blank" rel="noopener noreferrer" class="author-handle" title="معاذ أبو عودة على كافة المنصات">@muathrabuouda</a>
                    <span style="margin-inline-start: 0.35rem;">على كافة المنصات &copy; {{ date('Y') }}</span>
                </div>
                <div class="footer-badge">
                    أوغاريت <span class="version-num">{{ $frameworkVersion }}</span>
                    <span aria-hidden="true" style="margin: 0 0.35rem;">•</span>
                    بي إتش بي <span class="version-num">{{ PHP_VERSION }}</span>
                </div>
            </div>
        </div>
    </footer>
</body>
</html>
