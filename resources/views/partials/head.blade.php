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
    
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        body {
            font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
        }
    </style>
    <!-- Security & Role Guard -->
    <script>
        (function() {
            const role = localStorage.getItem("bengkel_role");
            const allowedRoles = @json($allowedRoles ?? ['admin']);
            if (!role) {
                alert("Sesi berakhir atau Anda belum masuk. Silakan masuk terlebih dahulu.");
                window.location.href = "{{ route('pilih-peran') }}";
                return;
            }
            if (!allowedRoles.includes(role)) {
                alert("Akses Ditolak! Anda tidak memiliki izin untuk mengakses halaman ini.");
                if (role === 'kasir') {
                    window.location.href = "{{ route('dasbor-kasir') }}";
                } else if (role === 'gudang') {
                    window.location.href = "{{ route('dasbor-gudang') }}";
                } else if (role === 'admin') {
                    window.location.href = "{{ route('dasbor') }}";
                } else {
                    window.location.href = "{{ route('pilih-peran') }}";
                }
            }
        })();
    </script>
</head>
