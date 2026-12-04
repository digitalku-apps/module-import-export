<x-dk::layouts.admin :title="__('import-export::import-export.wizard.title', ['name' => $importer->label()])" :description="$importer->description()"
                     :breadcrumbs="[__('dk::menu.tools') => null, __('import-export::import-export.menu') => route('dk.import-export.admin.index'), $importer->label() => null]">
    <livewire:dk-import-wizard :importer="$importer->key()" :record="$record?->id" />
</x-dk::layouts.admin>
