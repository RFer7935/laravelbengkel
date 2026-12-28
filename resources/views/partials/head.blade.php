<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Bengkel Pro' }}</title>
    <!-- Google Fonts: Inter & Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    @vite(['resources/css/app.css', 'resources/js/date-input.js'])

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script src="{{ asset('js/tanggal.js') }}?v={{ @filemtime(public_path('js/tanggal.js')) }}"></script>
    <script src="{{ asset('js/form-ux.js') }}?v={{ @filemtime(public_path('js/form-ux.js')) }}" defer></script>

    <style>
        body {
            font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
        }
        body.swal2-shown,
        body.swal2-toast-shown {
            padding-right: 0 !important;
        }
        /* K226: pesan dan dialog SweetAlert selalu di atas popup aplikasi (z-index tertinggi 9999). */
        .swal2-container {
            z-index: 10000;
        }
    </style>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="user-name" content="{{ auth()->user()->name ?? '' }}">
    @auth
    <script>
        window.BengkelPro = {
            user: @json(auth()->user()->only(['id', 'name', 'username'])),
            role: '{{ auth()->user()->role ? auth()->user()->role->name : "" }}',
            csrfToken: '{{ csrf_token() }}',
            hppVisible: @json(\App\Models\Product::hppVisibleTo(auth()->user())),
            hppCanUnlock: @json(\App\Models\Product::hppRequiresAdminUnlock(auth()->user())),
            hppUnlocked: @json(\App\Models\Product::hppRevealedTo(auth()->user()))
        };
        localStorage.setItem("bengkel_role", window.BengkelPro.role);
        localStorage.setItem("bengkel_current_user", JSON.stringify({
            username: window.BengkelPro.user.username,
            name: window.BengkelPro.user.name,
            role: window.BengkelPro.role
        }));
    </script>
    @endauth
</head>
