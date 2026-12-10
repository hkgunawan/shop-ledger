@props(['daysLeft'])

@if ($daysLeft < 0)
    <flux:badge color="red" size="sm">{{ __('Expired :days days ago', ['days' => -$daysLeft]) }}</flux:badge>
@elseif ($daysLeft === 0)
    <flux:badge color="red" size="sm">{{ __('Expires today') }}</flux:badge>
@else
    <flux:badge :color="$daysLeft <= 30 ? 'amber' : 'zinc'" size="sm">{{ __(':days days left', ['days' => $daysLeft]) }}</flux:badge>
@endif
