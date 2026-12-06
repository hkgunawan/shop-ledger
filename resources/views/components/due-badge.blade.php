@props(['date'])

@if ($date === null)
    <span class="text-zinc-400">—</span>
@elseif ($date->isPast() && ! $date->isToday())
    <flux:badge color="red" size="sm">{{ __('Late since :date', ['date' => $date->translatedFormat('j M')]) }}</flux:badge>
@elseif ($date->isToday())
    <flux:badge color="amber" size="sm">{{ __('Today') }}</flux:badge>
@else
    <flux:badge color="zinc" size="sm">{{ $date->translatedFormat('j M Y') }}</flux:badge>
@endif
