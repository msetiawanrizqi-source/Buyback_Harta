@vite('resources/js/filament/sweet-alert.js')

@if (session()->has('sweet-alert'))
    <script>
        window.pendingSweetAlert = @js(session('sweet-alert'));
    </script>
@endif
