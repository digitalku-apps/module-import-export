@php
    $importers = app(\Digitalku\Modules\ImportExport\Import\ImporterRegistry::class)->available();
    $t = fn (string $key, array $r = []) => __('import-export::import-export.'.$key, $r);
@endphp
<x-dk::layouts.admin :title="$t('menu')" :description="$t('intro')"
                     :breadcrumbs="[__('dk::menu.tools') => null, $t('menu') => null]">
    <div class="space-y-6">
        <x-dk::card :title="$t('importers_title')" :description="$t('importers_help')">
            @if ($importers === [])
                <x-dk::empty-state icon="upload" :title="$t('no_importers')" />
            @else
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($importers as $importer)
                        <a href="{{ route('dk.import-export.admin.import', $importer->key()) }}"
                           class="group flex items-start gap-3 rounded-lg border border-gray-200 p-4 transition hover:border-primary-400 hover:bg-primary-50/40 dark:border-gray-800 dark:hover:bg-primary-950/30">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-md bg-primary-50 text-primary-600 dark:bg-primary-950 dark:text-primary-400">
                                <x-dk::icon name="file-up" class="size-5" />
                            </span>
                            <span class="min-w-0">
                                <span class="block font-medium text-gray-900 group-hover:text-primary-700 dark:text-gray-100">{{ $importer->label() }}</span>
                                @if ($importer->description())<span class="mt-0.5 block text-sm text-gray-500">{{ $importer->description() }}</span>@endif
                            </span>
                        </a>
                    @endforeach
                </div>
            @endif
        </x-dk::card>

        <div class="space-y-3">
            <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ $t('history_imports') }}</h2>
            <livewire:dk-imports-table />
        </div>

        <div class="space-y-3">
            <div>
                <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ $t('history_exports') }}</h2>
                <p class="text-sm text-gray-500">{{ $t('history_exports_help', ['rows' => number_format((int) config('dk-import-export.queue_threshold'), 0, ',', '.'), 'hours' => config('dk-import-export.download_hours')]) }}</p>
            </div>
            <livewire:dk-exports-table />
        </div>
    </div>
</x-dk::layouts.admin>
