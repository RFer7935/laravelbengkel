{{-- K99a: daftar menu sidebar kasir/gudang/pegawai dari App\Support\SidebarMenu (menu dasar + modul yang diberikan admin). --}}
@foreach(\App\Support\SidebarMenu::for(auth()->user(), $sidebarRole) as $item)
    <a href="{{ $item['href'] }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === $item['key'] ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
            @foreach($item['icon'] as $d)
                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $d }}" />
            @endforeach
        </svg>
        <span class="text-sm font-medium">{{ $item['label'] }}</span>
    </a>
@endforeach
