@props(['label', 'amount', 'strong' => false, 'muted' => false, 'large' => false])

<div @class(['flex items-baseline justify-between gap-4', 'font-semibold' => $strong, 'text-lg' => $large])>
    <span @class(['text-zinc-500 dark:text-zinc-400 ps-3' => $muted])>{{ $label }}</span>
    <span @class(['tabular-nums', 'text-red-700 dark:text-red-400' => $amount < 0 && $strong])>@money($amount)</span>
</div>
