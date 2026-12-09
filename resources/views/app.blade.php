<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="PulseBoard — self-hosted Kanban project management with real-time collaboration, GitLab and Figma integrations.">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title data-inertia>{{ config('app.name', 'Laravel') }}</title>

        <link rel="icon" type="image/svg+xml" href="/favicon.svg">

        {{-- Apply the color scheme before first paint. Signed-in users' saved
             preference wins (and seeds localStorage for MUI); guests use the
             last mode chosen on this device. Dark is the default. Keep the
             key/attribute in sync with resources/js/theme/index.ts. --}}
        <script>
            (function () {
                var key = 'pulseboard-color-mode';
                var saved = @json(auth()->user()?->theme_preference);
                var mode = saved;
                try {
                    if (saved) {
                        localStorage.setItem(key, saved);
                    } else {
                        mode = localStorage.getItem(key);
                    }
                } catch (e) {}
                if (mode !== 'light' && mode !== 'dark' && mode !== 'system') {
                    mode = 'dark';
                }
                var scheme = mode === 'system'
                    ? (window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark')
                    : mode;
                document.documentElement.setAttribute('data-color-scheme', scheme);
            })();
        </script>
        <meta name="color-scheme" content="dark light">

        <!-- Scripts -->
        @routes
        @viteReactRefresh
        @vite('resources/js/app.tsx')
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
