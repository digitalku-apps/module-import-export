@php
    $t = fn (string $key, array $r = []) => __('import-export::import-export.'.$key, $r);
    $steps = ['upload', 'mapping', 'preview', 'result'];
    $current = array_search($step, $steps, true);
    $columns = $importer->columns();
@endphp
<div class="space-y-6">
    {{-- Steps --}}
    <ol class="flex flex-wrap items-center gap-2 text-sm">
        @foreach ($steps as $i => $name)
            <li class="flex items-center gap-2">
                <span @class([
                    'flex size-6 items-center justify-center rounded-full text-xs font-semibold',
                    'bg-primary-600 text-primary-fg' => $i === $current,
                    'bg-success-100 text-success-700 dark:bg-success-950 dark:text-success-300' => $i < $current,
                    'bg-gray-100 text-gray-500 dark:bg-gray-800' => $i > $current,
                ])>@if ($i < $current)<x-dk::icon name="check" class="size-3.5" />@else{{ $i + 1 }}@endif</span>
                <span @class(['font-medium text-gray-900 dark:text-gray-100' => $i === $current, 'text-gray-500' => $i !== $current])>{{ $t('wizard.steps.'.$name) }}</span>
                @if (! $loop->last)<x-dk::icon name="chevron-right" class="size-4 text-gray-300 rtl:rotate-180" />@endif
            </li>
        @endforeach
    </ol>

    @if ($step === 'upload')
        <div class="grid gap-6 lg:grid-cols-3">
            <x-dk::card :title="$t('wizard.template_title')" :description="$t('wizard.template_help')">
                <div class="flex flex-wrap gap-2">
                    <x-dk::button variant="outline" icon="file-spreadsheet" :href="route('dk.import-export.admin.template', [$importer->key(), 'format' => 'xlsx'])">Excel (XLSX)</x-dk::button>
                    <x-dk::button variant="outline" icon="file" :href="route('dk.import-export.admin.template', [$importer->key(), 'format' => 'csv'])">CSV</x-dk::button>
                </div>
                <ul class="mt-4 space-y-1 text-sm text-gray-600 dark:text-gray-400">
                    @foreach ($columns as $column)
                        <li><span class="font-medium text-gray-800 dark:text-gray-200">{{ $column->getLabel() }}</span>@if ($column->isRequired())<span class="text-danger-600"> *</span>@endif @if ($column->getHint())<span class="text-gray-500"> — {{ $column->getHint() }}</span>@endif</li>
                    @endforeach
                </ul>
            </x-dk::card>

            <x-dk::card class="lg:col-span-2" :title="$t('wizard.upload_title')" :description="$t('wizard.upload_help', ['mb' => $maxMb, 'rows' => number_format((int) config('dk-import-export.max_rows'), 0, ',', '.')])">
                <div class="space-y-4">
                    <label for="dk-import-file" x-data="{ over: false }" @dragover.prevent="over = true" @dragleave="over = false" @drop="over = false"
                           :class="over ? 'border-primary-500 bg-primary-50 dark:bg-primary-950' : 'border-gray-300 dark:border-gray-700'"
                           class="relative flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed p-8 text-center text-sm text-gray-500 transition">
                        <x-dk::icon name="file-up" class="size-8 text-gray-400" />
                        <span>@if ($file){{ $file->getClientOriginalName() }}@else{{ __('dk::ui.form.drop_file') }}@endif</span>
                        <span class="text-xs text-gray-400">XLSX, CSV</span>
                        <input id="dk-import-file" type="file" wire:model="file" accept=".xlsx,.csv" class="absolute inset-0 cursor-pointer opacity-0">
                        <span wire:loading wire:target="file" class="text-xs text-primary-600">{{ __('dk::ui.loading') }}</span>
                    </label>
                    @error('file')<p class="text-sm text-danger-600">{{ $message }}</p>@enderror
                    <div class="flex justify-end">
                        <x-dk::button icon="arrow-right" wire:click="submitFile" wire:loading.attr="disabled" wire:target="submitFile,file">{{ $t('wizard.next') }}</x-dk::button>
                    </div>
                </div>
            </x-dk::card>
        </div>
    @endif

    @if ($step === 'mapping' && $record)
        <x-dk::card :title="$t('wizard.mapping_title')" :description="$t('wizard.mapping_help', ['file' => $record->file_name, 'rows' => $record->total])">
            <form wire:submit="toPreview" class="space-y-4">
                <div class="divide-y divide-gray-100 dark:divide-gray-800">
                    @foreach ($columns as $column)
                        <div class="grid items-center gap-2 py-2.5 sm:grid-cols-2">
                            <label for="dk-map-{{ $column->name }}" class="text-sm font-medium text-gray-800 dark:text-gray-200">
                                {{ $column->getLabel() }}@if ($column->isRequired())<span class="text-danger-600"> *</span>@endif
                                @if ($column->getHint())<span class="block text-xs font-normal text-gray-500">{{ $column->getHint() }}</span>@endif
                            </label>
                            <select id="dk-map-{{ $column->name }}" wire:model="mapping.{{ $column->name }}" class="dk-input">
                                <option value="">{{ $t('wizard.not_used') }}</option>
                                @foreach ($record->headers ?? [] as $index => $header)
                                    <option value="{{ $index }}">{{ $header !== '' ? $header : $t('wizard.column_n', ['n' => $index + 1]) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>
                @error('mapping')<x-dk::alert variant="danger">{{ $message }}</x-dk::alert>@enderror
                <div class="flex justify-end gap-2">
                    <x-dk::button type="submit" icon="arrow-right" wire:loading.attr="disabled">{{ $t('wizard.to_preview') }}</x-dk::button>
                </div>
            </form>
        </x-dk::card>
    @endif

    @if ($step === 'preview' && $record && $preview)
        @php($counts = $preview['counts'])
        <div class="grid gap-4 sm:grid-cols-4">
            <x-dk::stat-card variant="success" :label="$t('preview.create')" :value="$counts['create']" icon="plus" />
            <x-dk::stat-card variant="info" :label="$t('preview.update')" :value="$counts['update']" icon="refresh-cw" />
            <x-dk::stat-card variant="secondary" :label="$t('preview.skip')" :value="$counts['skip']" icon="skip-forward" />
            <x-dk::stat-card variant="danger" :label="$t('preview.fail')" :value="$counts['fail']" icon="circle-alert" />
        </div>

        <x-dk::card :title="$t('preview.title')" :description="$t('preview.help', ['shown' => count($preview['rows']), 'total' => $record->total])" :padding="false">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500 dark:bg-gray-800/50">
                        <tr>
                            <th class="px-3 py-2 text-start">{{ $t('preview.line') }}</th>
                            <th class="px-3 py-2 text-start">{{ $t('preview.action') }}</th>
                            @foreach ($columns as $column)<th class="px-3 py-2 text-start whitespace-nowrap">{{ $column->getLabel() }}</th>@endforeach
                            <th class="px-3 py-2 text-start">{{ $t('preview.notes') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($preview['rows'] as $row)
                            <tr @class(['bg-danger-50/60 dark:bg-danger-950/30' => $row['action'] === 'fail'])>
                                <td class="px-3 py-2 text-gray-500">{{ $row['line'] }}</td>
                                <td class="px-3 py-2">
                                    <x-dk::badge :variant="['create' => 'success', 'update' => 'info', 'skip' => 'gray', 'fail' => 'danger'][$row['action']]">{{ $t('preview.actions.'.$row['action']) }}</x-dk::badge>
                                </td>
                                @foreach ($columns as $column)
                                    @php($error = $row['errors'][$column->name] ?? null)
                                    <td @class(['px-3 py-2 whitespace-nowrap', 'text-danger-700 font-medium dark:text-danger-300' => $error]) @if ($error) title="{{ $error }}" @endif>
                                        {{ $column->name === 'password' && $row['values'][$column->name] !== '' ? '••••••' : \Illuminate\Support\Str::limit($row['values'][$column->name] ?? '', 40) }}
                                        @if ($error)<x-dk::icon name="circle-alert" class="inline size-3.5" />@endif
                                    </td>
                                @endforeach
                                <td class="px-3 py-2 text-xs text-danger-700 dark:text-danger-300">
                                    {{ collect($row['errors'])->map(fn ($m, $f) => $f === '_' ? $m : (collect($columns)->firstWhere('name', $f)?->getLabel() ?? $f).': '.$m)->implode('; ') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-slot:footer>
                <div class="me-auto flex flex-wrap items-center gap-4">
                    @if ($importer->supportsUpdate())
                        <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="mode" value="create" class="accent-primary-600"> {{ $t('modes.create') }}</label>
                        <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="mode" value="upsert" class="accent-primary-600"> {{ $t('modes.upsert') }}</label>
                    @endif
                </div>
                <x-dk::button variant="outline" icon="arrow-left" wire:click="backToMapping">{{ $t('wizard.back') }}</x-dk::button>
                <x-dk::button icon="play" wire:click="run" wire:loading.attr="disabled" wire:target="run"
                              :disabled="$counts['create'] + $counts['update'] === 0">{{ $t('wizard.run', ['count' => $counts['create'] + $counts['update']]) }}</x-dk::button>
            </x-slot:footer>
        </x-dk::card>
        @error('mapping')<x-dk::alert variant="danger">{{ $message }}</x-dk::alert>@enderror
    @endif

    @if ($step === 'result' && $record)
        <div @if (! $record->isFinished()) wire:poll.3s @endif>
            @if (! $record->isFinished())
                <x-dk::alert variant="info" :title="$t('result.running_title')">{{ $t('result.running', ['rows' => $record->total]) }}</x-dk::alert>
            @elseif ($record->status === 'failed')
                <x-dk::alert variant="danger" :title="$t('result.failed_title')">{{ $record->error }}</x-dk::alert>
            @else
                <x-dk::alert :variant="$record->failed > 0 ? 'warning' : 'success'" :title="$t('result.done_title')">{{ $t('result.done', ['file' => $record->file_name]) }}</x-dk::alert>
            @endif

            <div class="mt-4 grid gap-4 sm:grid-cols-4">
                <x-dk::stat-card variant="primary" :label="$t('result.created')" :value="$record->created" icon="plus" />
                <x-dk::stat-card variant="secondary" :label="$t('result.updated')" :value="$record->updated" icon="refresh-cw" />
                <x-dk::stat-card variant="info" :label="$t('result.skipped')" :value="$record->skipped" icon="skip-forward" />
                <x-dk::stat-card variant="accent" :label="$t('result.failed')" :value="$record->failed" icon="circle-alert" />
            </div>

            <div class="mt-4 flex flex-wrap gap-2">
                @if ($record->failed_path)
                    <x-dk::button variant="outline" icon="file-warning" :href="route('dk.import-export.admin.imports.failed', $record->id)">{{ $t('result.download_failed') }}</x-dk::button>
                @endif
                <x-dk::button variant="outline" icon="upload" :href="route('dk.import-export.admin.import', $importer->key())">{{ $t('result.again') }}</x-dk::button>
                <x-dk::button variant="ghost" icon="history" :href="route('dk.import-export.admin.index')">{{ $t('result.history') }}</x-dk::button>
            </div>
            @if ($record->failed_path)<p class="mt-2 text-sm text-gray-500">{{ $t('result.failed_help') }}</p>@endif
        </div>
    @endif
</div>
