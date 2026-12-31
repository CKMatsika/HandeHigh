@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-5xl space-y-5">
    <div>
        <a href="{{ $requisition ? route('admin.procurement.requisitions.show', $requisition) : route('admin.procurement.index') }}" class="text-xs text-indigo-300 hover:text-indigo-200">&larr; {{ $requisition ? 'Back to Requisition' : 'Procurement' }}</a>
        <h1 class="mt-2 text-2xl font-bold text-slate-50">{{ $requisition ? 'Edit & Revise Requisition ' . $requisition->requisition_number : 'New requisition' }}</h1>
        <p class="mt-1 text-sm text-slate-400">{{ $requisition ? 'Update your requested items or justification, then save or resubmit for approval.' : 'Save a draft, review it, then submit it for approval.' }}</p>
    </div>

    <form method="POST" action="{{ $requisition ? route('admin.procurement.requisitions.update', $requisition) : route('admin.procurement.requisitions.store') }}" class="space-y-6 rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
        @csrf
        @if($requisition)
            @method('PUT')
        @endif
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <div>
                <label for="department_id" class="mb-1 block text-xs font-medium text-slate-300">Requesting department</label>
                <select id="department_id" name="department_id" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100">
                    <option value="">Select department (optional)</option>
                    @foreach($departments as $department)
                        <option value="{{ $department->id }}" @selected(old('department_id', $requisition?->department_id) == $department->id)>{{ $department->name }}</option>
                    @endforeach
                </select>
                @error('department_id')<p class="mt-1 text-xs text-rose-400">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="delivery_warehouse_id" class="mb-1 block text-xs font-medium text-slate-300">Requested delivery warehouse</label>
                <select id="delivery_warehouse_id" name="delivery_warehouse_id" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100">
                    <option value="">Stores to assign</option>
                    @foreach($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected(old('delivery_warehouse_id', $requisition?->delivery_warehouse_id) == $warehouse->id)>{{ $warehouse->name }}</option>
                    @endforeach
                </select>
                @error('delivery_warehouse_id')<p class="mt-1 text-xs text-rose-400">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="needed_by" class="mb-1 block text-xs font-medium text-slate-300">Needed by</label>
                <input type="date" id="needed_by" name="needed_by" value="{{ old('needed_by', $requisition?->needed_by?->format('Y-m-d')) }}" min="{{ now()->toDateString() }}" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100">
                @error('needed_by')<p class="mt-1 text-xs text-rose-400">{{ $message }}</p>@enderror
            </div>
        </div>

        <div>
            <label for="purpose" class="mb-1 block text-xs font-medium text-slate-300">Purpose / justification</label>
            <textarea id="purpose" name="purpose" rows="3" required maxlength="2000" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100">{{ old('purpose', $requisition?->purpose) }}</textarea>
            @error('purpose')<p class="mt-1 text-xs text-rose-400">{{ $message }}</p>@enderror
        </div>

        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold text-slate-100">Requested items (Physical Stock or Services)</h2>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" id="open-quick-item-modal" class="rounded-lg border border-emerald-500/50 bg-emerald-600/20 px-3 py-2 text-xs font-semibold text-emerald-200 hover:bg-emerald-600/35 transition">
                        + Add Missing Stock / Service
                    </button>
                    <button type="button" id="add-item" class="rounded-lg border border-slate-700 px-3 py-2 text-xs text-slate-200 hover:bg-slate-800">Add another item</button>
                </div>
            </div>
            @error('items')<p class="text-xs text-rose-400">{{ $message }}</p>@enderror
            @error('items.*.inventory_item_id')<p class="text-xs text-rose-400">{{ $message }}</p>@enderror
            @error('items.*.quantity')<p class="text-xs text-rose-400">{{ $message }}</p>@enderror
            @php
                $initialItems = old('items');
                if (! is_array($initialItems)) {
                    $initialItems = ($requisition && $requisition->items->isNotEmpty())
                        ? $requisition->items->map(fn ($li) => ['inventory_item_id' => $li->inventory_item_id, 'quantity' => (float) $li->quantity, 'notes' => $li->notes])->all()
                        : [['inventory_item_id' => '', 'quantity' => '', 'notes' => '']];
                }
            @endphp
            <div id="items" class="space-y-3">
                @foreach($initialItems as $index => $line)
                    <div class="item-row grid grid-cols-1 gap-3 rounded-xl border border-slate-800 p-4 md:grid-cols-12">
                        <div class="md:col-span-6">
                            <label class="mb-1 block text-xs text-slate-400">Catalogue item / service</label>
                            <select name="items[{{ $index }}][inventory_item_id]" class="item-select w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100">
                                <option value="">Select item or service…</option>
                                @foreach($items as $item)
                                    @php
                                        $tTag = $item->item_type === 'service' ? 'Service' : ($item->item_type === 'asset' ? 'Asset' : 'Stock');
                                    @endphp
                                    <option value="{{ $item->id }}" @selected(($line['inventory_item_id'] ?? '') == $item->id)>[{{ $tTag }}] {{ $item->name }} · {{ $item->code }} ({{ $item->unit_of_measure }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="mb-1 block text-xs text-slate-400">Quantity</label>
                            <input type="number" name="items[{{ $index }}][quantity]" value="{{ $line['quantity'] ?? '' }}" min="0.0001" step="0.0001" class="item-quantity w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100">
                        </div>
                        <div class="md:col-span-3">
                            <label class="mb-1 block text-xs text-slate-400">Line note</label>
                            <input name="items[{{ $index }}][notes]" value="{{ $line['notes'] ?? '' }}" maxlength="1000" class="item-notes w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100">
                        </div>
                        <div class="flex items-end md:col-span-1">
                            <button type="button" class="remove-item w-full rounded-lg border border-slate-700 px-3 py-2 text-xs text-rose-300 hover:bg-slate-800">Remove</button>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex flex-wrap justify-end gap-3 border-t border-slate-800 pt-4">
            <a href="{{ $requisition ? route('admin.procurement.requisitions.show', $requisition) : route('admin.procurement.index') }}" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300 hover:bg-slate-800">Cancel</a>
            <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">{{ $requisition ? 'Save Changes' : 'Save draft' }}</button>
            @if($requisition)
                <button type="submit" name="resubmit" value="1" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-500">Save &amp; Resubmit for Approval</button>
            @endif
        </div>
    </form>
</div>

<template id="item-template">
    <div class="item-row grid grid-cols-1 gap-3 rounded-xl border border-slate-800 p-4 md:grid-cols-12">
        <div class="md:col-span-6">
            <label class="mb-1 block text-xs text-slate-400">Catalogue item / service</label>
            <select class="item-select w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100">
                <option value="">Select item or service…</option>
                @foreach($items as $item)
                    @php
                        $tTag = $item->item_type === 'service' ? 'Service' : ($item->item_type === 'asset' ? 'Asset' : 'Stock');
                    @endphp
                    <option value="{{ $item->id }}">[{{ $tTag }}] {{ $item->name }} · {{ $item->code }} ({{ $item->unit_of_measure }})</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-2">
            <label class="mb-1 block text-xs text-slate-400">Quantity</label>
            <input type="number" min="0.0001" step="0.0001" class="item-quantity w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100">
        </div>
        <div class="md:col-span-3">
            <label class="mb-1 block text-xs text-slate-400">Line note</label>
            <input maxlength="1000" class="item-notes w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100">
        </div>
        <div class="flex items-end md:col-span-1">
            <button type="button" class="remove-item w-full rounded-lg border border-slate-700 px-3 py-2 text-xs text-rose-300 hover:bg-slate-800">Remove</button>
        </div>
    </div>
</template>

{{-- Quick-Add Missing Physical Stock or Service Modal --}}
<div id="quickItemModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm">
    <div class="w-full max-w-md rounded-2xl border border-slate-700 bg-slate-900 p-5 shadow-2xl space-y-4">
        <div class="flex items-start justify-between gap-2">
            <div>
                <h3 class="text-base font-semibold text-slate-100">Quick-Add Missing Stock or Service</h3>
                <p class="text-xs text-slate-400 mt-0.5">Adds directly to your school catalogue and selects it in your requisition without losing this form.</p>
            </div>
            <button type="button" id="close-quick-item-modal" class="text-slate-400 hover:text-slate-100">✕</button>
        </div>

        <div id="quickItemError" class="hidden rounded-lg border border-rose-500/40 bg-rose-950/40 px-3 py-2 text-xs text-rose-200"></div>

        <div class="space-y-3 text-xs">
            <div>
                <label class="block text-slate-300 mb-1.5 font-medium">Item Type *</label>
                <div class="grid grid-cols-3 gap-2">
                    <label class="flex items-center justify-center gap-1.5 rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 cursor-pointer hover:border-indigo-500">
                        <input type="radio" name="qi_type" value="consumable" checked class="text-indigo-500">
                        <span class="text-slate-100 font-medium">Physical Stock</span>
                    </label>
                    <label class="flex items-center justify-center gap-1.5 rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 cursor-pointer hover:border-indigo-500">
                        <input type="radio" name="qi_type" value="service" class="text-indigo-500">
                        <span class="text-slate-100 font-medium">Service</span>
                    </label>
                    <label class="flex items-center justify-center gap-1.5 rounded-lg border border-slate-700 bg-slate-950/60 px-2.5 py-2 cursor-pointer hover:border-indigo-500">
                        <input type="radio" name="qi_type" value="asset" class="text-indigo-500">
                        <span class="text-slate-100 font-medium">Fixed Asset</span>
                    </label>
                </div>
            </div>

            <div>
                <label for="qi_name" class="block text-slate-300 mb-1 font-medium">Item or Service Name *</label>
                <input type="text" id="qi_name" maxlength="180" placeholder="e.g. A4 Bond Paper, Plumbing Repair, Bus Hire…"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="qi_uom" class="block text-slate-300 mb-1 font-medium">Unit of Measure *</label>
                    <input type="text" id="qi_uom" maxlength="30" value="Units" placeholder="Units, Boxes, Service, Hours…"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100">
                </div>
                <div>
                    <label for="qi_code" class="block text-slate-300 mb-1 font-medium">Code (Optional)</label>
                    <input type="text" id="qi_code" maxlength="50" placeholder="Auto-generated if blank"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100">
                </div>
            </div>

            <div>
                <label for="qi_category" class="block text-slate-300 mb-1 font-medium">Category (Optional)</label>
                <select id="qi_category" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100">
                    <option value="">Auto-assign (General Stock / Services)</option>
                    @foreach($categories ?? [] as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="qi_description" class="block text-slate-300 mb-1 font-medium">Description (Optional)</label>
                <input type="text" id="qi_description" maxlength="500" placeholder="Brief specification or service details"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100">
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-slate-800">
                <button type="button" id="cancel-quick-item-modal" class="rounded-lg border border-slate-700 px-3 py-1.5 text-slate-300 hover:bg-slate-800">Cancel</button>
                <button type="button" id="save-quick-item-btn" class="rounded-lg bg-emerald-600 px-4 py-1.5 font-semibold text-white hover:bg-emerald-500">Save &amp; Select Item</button>
            </div>
        </div>
    </div>
</div>

<script>
    (() => {
        const container = document.getElementById('items');
        const template = document.getElementById('item-template');
        const addButton = document.getElementById('add-item');
        const quickModal = document.getElementById('quickItemModal');
        const openQuickBtn = document.getElementById('open-quick-item-modal');
        const closeQuickBtn = document.getElementById('close-quick-item-modal');
        const cancelQuickBtn = document.getElementById('cancel-quick-item-modal');
        const saveQuickBtn = document.getElementById('save-quick-item-btn');
        const quickErr = document.getElementById('quickItemError');
        const quickStoreUrl = @json(route('admin.procurement.items.quick-store'));
        const csrfToken = @json(csrf_token());
        let nextIndex = {{ count(old('items', [['inventory_item_id' => '', 'quantity' => '', 'notes' => '']])) }};

        const updateRows = () => {
            const rows = [...container.querySelectorAll('.item-row')];
            rows.forEach((row, index) => {
                row.querySelector('.item-select').name = `items[${index}][inventory_item_id]`;
                row.querySelector('.item-quantity').name = `items[${index}][quantity]`;
                const notesInput = row.querySelector('.item-notes');
                if (notesInput) notesInput.name = `items[${index}][notes]`;
                row.querySelector('.remove-item').disabled = rows.length === 1;
                row.querySelector('.remove-item').classList.toggle('opacity-40', rows.length === 1);
            });
        };

        addButton.addEventListener('click', () => {
            const row = template.content.firstElementChild.cloneNode(true);
            row.dataset.row = String(nextIndex++);
            container.appendChild(row);
            updateRows();
        });

        container.addEventListener('click', (event) => {
            const button = event.target.closest('.remove-item');
            if (button && container.querySelectorAll('.item-row').length > 1) {
                button.closest('.item-row').remove();
                updateRows();
            }
        });

        // Quick-Add Physical Stock / Service Modal
        const openModal = () => {
            quickErr.classList.add('hidden');
            quickModal.classList.remove('hidden');
            quickModal.classList.add('flex');
            document.getElementById('qi_name').focus();
        };
        const closeModal = () => {
            quickModal.classList.add('hidden');
            quickModal.classList.remove('flex');
        };
        openQuickBtn.addEventListener('click', openModal);
        closeQuickBtn.addEventListener('click', closeModal);
        cancelQuickBtn.addEventListener('click', closeModal);

        // Adjust default unit of measure when switching between Stock and Service
        document.querySelectorAll('input[name="qi_type"]').forEach((radio) => {
            radio.addEventListener('change', () => {
                const uomInput = document.getElementById('qi_uom');
                if (!uomInput) return;
                if (radio.value === 'service' && (uomInput.value === 'Units' || uomInput.value === '')) {
                    uomInput.value = 'Service';
                } else if (radio.value !== 'service' && (uomInput.value === 'Service' || uomInput.value === '')) {
                    uomInput.value = 'Units';
                }
            });
        });

        saveQuickBtn.addEventListener('click', () => {
            const typeEl = document.querySelector('input[name="qi_type"]:checked');
            const name = document.getElementById('qi_name').value.trim();
            const uom = document.getElementById('qi_uom').value.trim();
            const code = document.getElementById('qi_code').value.trim();
            const categoryId = document.getElementById('qi_category').value;
            const description = document.getElementById('qi_description').value.trim();

            if (!name || !uom) {
                quickErr.textContent = 'Please enter both the Item/Service Name and Unit of Measure.';
                quickErr.classList.remove('hidden');
                return;
            }

            quickErr.classList.add('hidden');
            saveQuickBtn.disabled = true;
            saveQuickBtn.textContent = 'Saving…';

            fetch(quickStoreUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({
                    item_type: typeEl ? typeEl.value : 'consumable',
                    name: name,
                    unit_of_measure: uom,
                    code: code || null,
                    inventory_category_id: categoryId ? Number(categoryId) : null,
                    description: description || null
                })
            })
            .then((r) => r.json().then((d) => ({ status: r.status, data: d })))
            .then(({ status, data }) => {
                if (status >= 400 || !data.ok) {
                    quickErr.textContent = data.message || 'Could not save item. Please check the fields.';
                    quickErr.classList.remove('hidden');
                    return;
                }

                const it = data.item;
                // Append to all existing row selects and the template select
                const allSelects = [
                    ...container.querySelectorAll('.item-select'),
                    template.content.querySelector('.item-select')
                ].filter(Boolean);

                allSelects.forEach((sel) => {
                    if (!sel.querySelector(`option[value="${it.id}"]`)) {
                        const opt = document.createElement('option');
                        opt.value = String(it.id);
                        opt.textContent = it.label;
                        sel.appendChild(opt);
                    }
                });

                // Auto-select in first empty row, or add a new row if all rows already have items
                let targetSelect = [...container.querySelectorAll('.item-select')].find((s) => !s.value);
                if (!targetSelect) {
                    const row = template.content.firstElementChild.cloneNode(true);
                    row.dataset.row = String(nextIndex++);
                    container.appendChild(row);
                    updateRows();
                    targetSelect = row.querySelector('.item-select');
                }
                if (targetSelect) {
                    targetSelect.value = String(it.id);
                }

                // Reset modal fields
                document.getElementById('qi_name').value = '';
                document.getElementById('qi_code').value = '';
                document.getElementById('qi_description').value = '';
                closeModal();
            })
            .catch(() => {
                quickErr.textContent = 'Network error while saving item. Please try again.';
                quickErr.classList.remove('hidden');
            })
            .finally(() => {
                saveQuickBtn.disabled = false;
                saveQuickBtn.textContent = 'Save & Select Item';
            });
        });

        updateRows();
    })();
</script>
@endsection
