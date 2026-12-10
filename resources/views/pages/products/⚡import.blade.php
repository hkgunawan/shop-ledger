<?php

use App\Actions\Catalog\ImportProducts;
use App\Support\Demo;
use App\Support\ProductSheet;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Title('Import products')] class extends Component {
    use WithFileUploads;

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    /** @var array{saved: bool, added: int, updated: int, problems: int, rows: list<array{line: int, name: string, action: string, errors: list<string>, notes: list<string>}>}|null */
    public ?array $preview = null;

    /** @var list<string> */
    public array $unknown = [];

    public function updatedFile(ImportProducts $import): void
    {
        $this->preview = null;
        $this->unknown = [];

        $this->validate(['file' => ['required', 'file', 'max:2048', 'extensions:csv,txt']]);

        $this->preview = $import->handle(auth()->user(), $this->sheet(), save: false);
    }

    public function import(ImportProducts $import): void
    {
        if (Demo::refuses()) {
            return;
        }

        $this->validate(['file' => ['required', 'file', 'max:2048', 'extensions:csv,txt']]);

        $result = $import->handle(auth()->user(), $this->sheet(), save: true);

        if (! $result['saved']) {
            $this->preview = $result;

            return;
        }

        Flux::toast(variant: 'success', text: __(':added products added, :updated updated.', ['added' => $result['added'], 'updated' => $result['updated']]));

        $this->redirectRoute('products.index', navigate: true);
    }

    /**
     * @return array{rows: list<array<string, string>>, lines: list<int>, columns: list<string>, unknown: list<string>}
     */
    private function sheet(): array
    {
        $sheet = ProductSheet::read((string) file_get_contents($this->file->getRealPath()));
        $this->unknown = $sheet['unknown'];

        return $sheet;
    }
}; ?>

<div>
    <x-page-header :title="__('Import products')" :subtitle="__('Bring the product list in from Excel or Google Sheets, or change many prices at once.')">
        <x-slot:actions>
            <flux:button icon="arrow-down-tray" :href="route('products.export')">{{ __('Download the product list') }}</flux:button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-8 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <flux:input type="file" wire:model="file" accept=".csv,.txt,text/csv" :label="__('Spreadsheet saved as CSV')" />
            <div wire:loading wire:target="file" class="text-sm text-zinc-500">{{ __('Reading the file…') }}</div>

            @if ($unknown !== [])
                <flux:callout icon="information-circle" :text="__('Columns left out: :columns.', ['columns' => implode(', ', $unknown)])" />
            @endif

            @if ($preview !== null)
                @if ($preview['problems'] > 0)
                    <flux:callout icon="exclamation-triangle" color="red" :heading="__(':count rows have a problem. Nothing is saved until they are fixed.', ['count' => $preview['problems']])" :text="__('Fix them in the spreadsheet, save it as CSV again and choose it here.')" />
                @else
                    <flux:callout icon="check-circle" color="green" :heading="__('Ready: :added new products, :updated updated.', ['added' => $preview['added'], 'updated' => $preview['updated']])" />
                @endif

                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('Row') }}</flux:table.column>
                        <flux:table.column>{{ __('Product') }}</flux:table.column>
                        <flux:table.column>{{ __('What happens') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($preview['rows'] as $row)
                            <flux:table.row :key="'r'.$row['line']">
                                <flux:table.cell class="tabular-nums text-zinc-500">{{ $row['line'] }}</flux:table.cell>
                                <flux:table.cell class="whitespace-normal font-medium">{{ $row['name'] }}</flux:table.cell>
                                <flux:table.cell class="whitespace-normal">
                                    @if ($row['errors'] !== [])
                                        @foreach ($row['errors'] as $error)
                                            <div class="text-sm text-red-600 dark:text-red-400">{{ $error }}</div>
                                        @endforeach
                                    @else
                                        <flux:badge size="sm" :color="$row['action'] === 'add' ? 'green' : 'blue'">{{ $row['action'] === 'add' ? __('New') : __('Update') }}</flux:badge>
                                        @foreach ($row['notes'] as $note)
                                            <div class="mt-1 text-xs text-zinc-500">{{ $note }}</div>
                                        @endforeach
                                    @endif
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>

                <flux:button variant="primary" icon="check" wire:click="import" :disabled="$preview['problems'] > 0 || \App\Support\Demo::enabled()">
                    {{ __('Save :count products', ['count' => $preview['added'] + $preview['updated']]) }}
                </flux:button>
            @endif
        </div>

        <flux:card class="h-fit min-w-0 space-y-3 text-sm">
            <flux:heading>{{ __('How to fill in the spreadsheet') }}</flux:heading>
            <flux:text>{{ __('The first row holds the column names; each row under it is one product. In Excel: File, Save As, then choose CSV.') }}</flux:text>
            <ul class="list-disc space-y-1 ps-5 text-zinc-600 dark:text-zinc-400">
                <li>{{ __('Name (needed), Code, Category, Unit') }}</li>
                <li>{{ __('Retail price, Trader price, Credit price: one price is enough, it is used for all three') }}</li>
                <li>{{ __('Minimum stock') }}</li>
                <li>{{ __('Stock, Cost per unit and Expiry date: only for new products, as their opening stock') }}</li>
            </ul>
            <flux:text>{{ __('A product already in the shop (same code, or same name) gets the filled-in cells; empty cells and its stock stay as they are. The downloaded list has the right columns: change the prices in it and bring it back.') }}</flux:text>
        </flux:card>
    </div>
</div>
