@props(['record'])

{{-- Status of a sale or a purchase: void, paid, or still owed. --}}
@if ($record->isVoided())
    <flux:badge color="zinc" size="sm">{{ __('Void') }}</flux:badge>
@elseif ($record->isPaidOff())
    <flux:badge color="green" size="sm">{{ __('Paid') }}</flux:badge>
@else
    <flux:badge color="amber" size="sm">{{ __('Owed') }}</flux:badge>
@endif
