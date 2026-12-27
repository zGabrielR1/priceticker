{{-- $product, $active. Guest pages are shared between visitors, so they hold no form token. --}}
@guest
<a href="{{ route('filament.admin.auth.login') }}" aria-label="Entrar para adicionar aos favoritos" class="grid size-9 place-items-center rounded-full border border-line bg-page/90 text-soft hover:text-ink">@svg('heroicon-o-heart', 'size-5')</a>
@else
<form method="post" action="{{ $active ? route('site.favorites.destroy', $product) : route('site.favorites.store', $product) }}" data-favorite data-login="{{ route('filament.admin.auth.login') }}">
    @csrf
    @if ($active) @method('delete') @endif
    <button aria-pressed="{{ $active ? 'true' : 'false' }}" aria-label="{{ $active ? 'Remover dos favoritos' : 'Adicionar aos favoritos' }}" class="group grid size-9 place-items-center rounded-full border border-line bg-page/90 text-soft hover:text-ink">
        @svg('heroicon-o-heart', 'size-5 group-aria-pressed:hidden')
        @svg('heroicon-s-heart', 'hidden size-5 text-rose-400 group-aria-pressed:block')
    </button>
</form>
@endguest
