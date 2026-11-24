<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="/favicon.ico" sizes="48x48">
    <link rel="icon" href="/favicon-32x32.png" type="image/png" sizes="32x32">
    <link rel="icon" href="/favicon-16x16.png" type="image/png" sizes="16x16">

    {{-- Inline script to detect system dark mode preference and apply it immediately --}}
    <script>
        (function() {
            const appearance = '{{ $appearance ?? 'system' }}';

            if (appearance === 'system') {
                const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                if (prefersDark) {
                    document.documentElement.classList.add('dark');
                }
            }
        })();
    </script>

    {{-- Inline style to set the HTML background color based on our theme in app.css --}}
    <style>
        html {
            background-color: oklch(1 0 0);
        }

        html.dark {
            background-color: oklch(0.145 0 0);
        }
    </style>

    @foreach (($page['props']['head'] ?? []) as $headTag)
        {!! $headTag !!}
    @endforeach

    {!! \App\Support\Seo::heroPreload() !!}

    <link rel="preload" href="{{ asset('fonts/instrument-sans/instrument-sans-latin-400-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/instrument-sans/instrument-sans-latin-500-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/instrument-sans/instrument-sans-latin-700-normal.woff2') }}" as="font" type="font/woff2" crossorigin>

    @vite(['resources/js/app.ts'])
</head>

<body class="font-sans antialiased">
    @if (! app()->isProduction())
        <div class="pointer-events-none fixed top-0 right-0 left-0 z-[9999] bg-yellow-500 py-0.5 text-center text-[10px] font-bold text-black print:hidden">
            {{ config('app.env') === 'staging' ? 'STAGING' : 'DEV' }}
        </div>
    @endif

    @inertia
</body>

</html>
