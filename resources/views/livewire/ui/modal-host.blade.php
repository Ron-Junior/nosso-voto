<div>
    @if ($this->modalClass !== null)
        <x-ui.modal :title="$title"
                    :subtitle="$subtitle"
                    :max-width="$maxWidth"
                    close-action="close">
            @livewire($this->modalClass, $params, key('modal-' . $activeModal . '-' . $instanceId))
        </x-ui.modal>
    @endif
</div>
