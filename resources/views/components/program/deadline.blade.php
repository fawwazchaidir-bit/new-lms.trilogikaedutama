@props(['deadline' => null, 'label', 'seats' => null])

@if (($deadline && $deadline->isFuture()) || ($deadline === null && $seats !== null))
    <div {{ $attributes->class(['rounded-lg bg-soft-rose-2 px-3 py-2 text-[13px] text-ink']) }}
        @if ($deadline) data-countdown-until="{{ $deadline->getTimestamp() * 1000 }}" @endif>
        @if ($deadline)
            <div class="flex flex-wrap items-baseline gap-x-1.5">
                <span>{{ $label }}</span>
                <time datetime="{{ $deadline->toIso8601String() }}" class="font-bold tabular-nums" data-countdown-value>
                    {{ $deadline->diffForHumans(now(), true) }}
                </time>
            </div>
        @endif
        @if ($seats !== null)
            <div data-seats-left>Sisa <strong>{{ number_format($seats, 0, ',', '.') }}</strong> kursi</div>
        @endif
    </div>
@endif
