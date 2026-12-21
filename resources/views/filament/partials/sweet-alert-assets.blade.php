@vite('resources/js/filament/sweet-alert.js')

@if (request()->routeIs('filament.admin.pages.checklist-pemeriksaan'))
    @vite('resources/js/filament/checklist-sort.js')
@endif

@if (session()->has('sweet-alert'))
    <script>
        window.pendingSweetAlert = @js(session('sweet-alert'));
    </script>
@endif
