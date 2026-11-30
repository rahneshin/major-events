<div class="space-y-5">
    @if ($stage === null)
        <div class="glass rounded-2xl p-8 text-center text-sm text-slate-500">{{ __('bracket.ui.no_bracket') }}</div>
    @elseif ($columns === [])
        <div class="glass rounded-2xl p-8 text-center text-sm text-slate-500">{{ __('bracket.ui.not_generated') }}</div>
    @else
        @foreach (['winners', 'losers', 'grand_final'] as $bracket)
            @if (! empty($columns[$bracket]))
                <section class="glass rounded-2xl p-5">
                    <h3 class="mb-3 text-sm font-bold text-slate-900">{{ __('bracket.ui.bracket_'.$bracket) }}</h3>
                    <div class="flex gap-4 overflow-x-auto pb-2">
                        @foreach ($columns[$bracket] as $round => $matches)
                            <div class="w-56 shrink-0 space-y-2" wire:key="col-{{ $bracket }}-{{ $round }}">
                                <p class="text-xs font-semibold text-slate-500">{{ $labels[$bracket][$round] }}</p>
                                @foreach ($matches as $match)
                                    <div class="rounded-xl border border-slate-200 bg-white p-3 text-xs {{ $match->status === \App\Enums\MatchStatus::Cancelled ? 'opacity-50' : '' }}" wire:key="m-{{ $match->id }}">
                                        <div class="mb-1 flex items-center justify-between text-[11px] text-slate-400">
                                            <span>{{ __('bracket.ui.match_n', ['n' => fa_num($match->number)]) }}</span>
                                            <span>{{ $this->statusLabel($match) }}</span>
                                        </div>
                                        @foreach (['a', 'b'] as $side)
                                            @php($won = $match->winner_id !== null && (int) $match->winner_id === (int) $match->{$side.'_id'})
                                            <div class="flex items-center justify-between gap-2 py-0.5 {{ $won ? 'font-bold text-emerald-700' : 'text-slate-700' }}">
                                                <span class="truncate">{{ $this->slot($match, $side) }}</span>
                                                @if ($match->{'score_'.$side} !== null)
                                                    <span class="tabular-nums">{{ fa_num($match->{'score_'.$side}) }}</span>
                                                @endif
                                            </div>
                                        @endforeach
                                        @if ($match->scheduled_at)
                                            <p class="mt-1 text-[11px] text-slate-400 tabular-nums">{{ fa_num(fa_date($match->scheduled_at, 'Y/m/d')) }} {{ fa_num($match->scheduled_at->format('H:i')) }}@if ($match->court) · {{ $match->court }}@endif</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach
    @endif
</div>
