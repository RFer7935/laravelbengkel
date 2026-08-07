{{-- Sidebar universal: super_admin selalu dapat sidebar admin penuh (semua menu),
     role lain dapat sidebar masing-masing. Memperbaiki bug: menu admin hilang
     saat super_admin membuka halaman milik role lain (gudang/kasir). --}}
@if(auth()->user()->hasRole('super_admin'))
    @include('partials.sidebar-admin', ['active' => $active ?? ''])
@elseif(auth()->user()->hasRole('kasir'))
    @include('partials.sidebar-cashier', ['active' => $active ?? ''])
@elseif(auth()->user()->hasRole('gudang'))
    @include('partials.sidebar-warehouse', ['active' => $active ?? ''])
@else
    @include('partials.sidebar-pegawai', ['active' => $active ?? ''])
@endif
