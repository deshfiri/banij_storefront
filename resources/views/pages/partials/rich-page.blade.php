{{-- A page written in Banij's editor ($page from RichPage::prepare): "On this page" beside it on wide screens, above it on phones --}}
<div class="doc-layout{{ $page['toc'] !== [] ? ' has-toc' : '' }}">
    @if ($page['toc'] !== [])
        <nav class="doc-toc" aria-label="{{ __('policies.toc') }}">
            <p class="doc-toc-title">{{ __('policies.toc') }}</p>
            <ol>
                @foreach ($page['toc'] as $index => $entry)
                    <li><a href="#{{ $entry['id'] }}">@if ($page['numbered'])<span class="doc-toc-num" aria-hidden="true">{{ num((string) ($index + 1)) }}</span>@endif<span>{{ $entry['text'] }}</span></a></li>
                @endforeach
            </ol>
        </nav>
    @endif
    <article class="ck-card doc">
        <div class="rt{{ $page['numbered'] ? ' rt-numbered' : '' }}">{!! $page['html'] !!}</div>
    </article>
</div>
