@extends('layouts.app')

@section('content')
    <div class="flex items-center justify-between mb-4">
        <div>
            <h1 class="text-lg font-semibold text-slate-50">Add Account / Subaccount</h1>
            <p class="text-xs text-slate-400 mt-1">Create a new ledger account or hierarchical subaccount in the Chart of Accounts.</p>
        </div>
        @if(!empty($returnTo))
            <a href="{{ $returnTo }}" class="text-xs text-sky-300 hover:text-white transition">← Return to Previous Screen</a>
        @else
            <a href="{{ route('admin.accounts.index') }}" class="text-xs text-slate-300 hover:text-white transition">← Back to Accounts</a>
        @endif
    </div>

    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-rose-500/30 bg-rose-500/10 p-4 text-xs text-rose-300">
            <p class="font-semibold mb-1">Please correct the following errors:</p>
            <ul class="list-disc list-inside space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
        <form method="POST" action="{{ route('admin.accounts.store') }}" class="space-y-5 text-xs text-slate-300">
            @csrf
            @if(!empty($returnTo))
                <input type="hidden" name="return_to" value="{{ $returnTo }}" />
            @endif
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-slate-400 font-medium mb-1">Account Code <span class="text-rose-400">*</span></label>
                    <input name="code" value="{{ old('code') }}" placeholder="e.g. 5101, 1103" class="w-full font-mono rounded-lg border border-slate-800 bg-slate-900/70 px-3 py-2 text-slate-100 placeholder:text-slate-600 focus:border-indigo-500 focus:ring-indigo-500" required />
                    <p class="text-[10px] text-slate-500 mt-1">Assets (1000s), Liabilities (2000-3000s), Equity (4000s), Revenue (5000s), Expenses (6000s).</p>
                </div>
                <div>
                    <label class="block text-slate-400 font-medium mb-1">Account Name <span class="text-rose-400">*</span></label>
                    <input name="name" value="{{ old('name') }}" placeholder="e.g. Form 1 Tuition Revenue" class="w-full rounded-lg border border-slate-800 bg-slate-900/70 px-3 py-2 text-slate-100 placeholder:text-slate-600 focus:border-indigo-500 focus:ring-indigo-500" required />
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-slate-400 font-medium mb-1">Account Type <span class="text-rose-400">*</span></label>
                    <select name="type" id="accountTypeSelect" class="w-full rounded-lg border border-slate-800 bg-slate-900/70 px-3 py-2 text-slate-100 focus:border-indigo-500 focus:ring-indigo-500" required>
                        @foreach(['asset' => 'Asset (1000–1999)', 'liability' => 'Liability (2000–3999)', 'equity' => 'Equity (4000–4999)', 'revenue' => 'Revenue (5000–5999)', 'expense' => 'Expense (6000–6999)'] as $typeKey => $typeLabel)
                            <option value="{{ $typeKey }}" @selected(old('type', $defaultType ?? $selectedParent?->type) === $typeKey)>{{ $typeLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-slate-400 font-medium mb-1">Category <span class="text-rose-400">*</span></label>
                    @php
                        $selectedCategory = old('category', $defaultCategory ?? $selectedParent?->category ?? 'tuition_revenue');
                    @endphp
                    <select name="category" id="accountCategorySelect" class="w-full rounded-lg border border-slate-800 bg-slate-900/70 px-3 py-2 text-slate-100 focus:border-indigo-500 focus:ring-indigo-500" required>
                        <optgroup label="Assets (1000s)">
                            <option value="bank" @selected($selectedCategory === 'bank')>Bank Account (bank)</option>
                            <option value="cash" @selected($selectedCategory === 'cash')>Cash / Petty Cash (cash)</option>
                            <option value="current_asset" @selected($selectedCategory === 'current_asset')>Current Asset (current_asset)</option>
                            <option value="receivable" @selected($selectedCategory === 'receivable')>Accounts / Fees Receivable (receivable)</option>
                            <option value="fixed_asset" @selected($selectedCategory === 'fixed_asset')>Fixed Asset (fixed_asset)</option>
                        </optgroup>
                        <optgroup label="Liabilities (2000-3000s)">
                            <option value="current_liability" @selected($selectedCategory === 'current_liability')>Current Liability (current_liability)</option>
                            <option value="payable" @selected($selectedCategory === 'payable')>Accounts Payable (payable)</option>
                            <option value="long_term_liability" @selected($selectedCategory === 'long_term_liability')>Long-Term Liability (long_term_liability)</option>
                        </optgroup>
                        <optgroup label="Equity (4000s)">
                            <option value="equity" @selected($selectedCategory === 'equity')>Equity / Capital (equity)</option>
                            <option value="retained_earnings" @selected($selectedCategory === 'retained_earnings')>Retained Earnings (retained_earnings)</option>
                        </optgroup>
                        <optgroup label="Revenue (5000s)">
                            <option value="tuition_revenue" @selected($selectedCategory === 'tuition_revenue')>Tuition & Fees Revenue (tuition_revenue)</option>
                            <option value="other_revenue" @selected($selectedCategory === 'other_revenue')>Other Revenue (other_revenue)</option>
                            <option value="grants" @selected($selectedCategory === 'grants')>Grants & Donations (grants)</option>
                        </optgroup>
                        <optgroup label="Expenses (6000-7000s)">
                            <option value="salary_expense" @selected($selectedCategory === 'salary_expense')>Salaries & Staff Expenses (salary_expense)</option>
                            <option value="utility_expense" @selected($selectedCategory === 'utility_expense')>Utilities (utility_expense)</option>
                            <option value="maintenance_expense" @selected($selectedCategory === 'maintenance_expense')>Repairs & Maintenance (maintenance_expense)</option>
                            <option value="supply_expense" @selected($selectedCategory === 'supply_expense')>Supplies & Materials (supply_expense)</option>
                            <option value="other_expense" @selected($selectedCategory === 'other_expense')>Other Operating Expenses (other_expense)</option>
                        </optgroup>
                    </select>
                </div>
                <div>
                    <label class="block text-slate-400 font-medium mb-1">Parent / Header Account</label>
                    <select name="parent_id" class="w-full rounded-lg border border-slate-800 bg-slate-900/70 px-3 py-2 text-slate-100 focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">None (Top-Level Root Class)</option>
                        @foreach($parents as $parent)
                            <option value="{{ $parent->id }}" @selected(old('parent_id', $selectedParent?->id) == $parent->id)>
                                {{ $parent->code }} — {{ $parent->name }} ({{ ucfirst($parent->type) }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="rounded-xl border border-slate-800 bg-slate-950/40 p-3 flex items-start gap-3">
                    <input type="checkbox" name="is_postable" id="is_postable" value="1" @checked(old('is_postable', true)) class="rounded border-slate-700 bg-slate-900 text-indigo-500 focus:ring-indigo-500 mt-1" />
                    <div>
                        <label for="is_postable" class="text-slate-200 font-medium cursor-pointer">Postable Account</label>
                        <p class="text-[11px] text-slate-500">Check this for detail/subaccounts that receive journal entries. Uncheck for summary/header classification headers (e.g. 5000 REVENUE).</p>
                    </div>
                </div>

                <div class="rounded-xl border border-slate-800 bg-slate-950/40 p-3 flex items-start gap-3">
                    <input type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', true)) class="rounded border-slate-700 bg-slate-900 text-indigo-500 focus:ring-indigo-500 mt-1" />
                    <div>
                        <label for="is_active" class="text-slate-200 font-medium cursor-pointer">Active Account</label>
                        <p class="text-[11px] text-slate-500">Active accounts are selectable in vouchers, fee structures, kiosk products, and commercial projects.</p>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-slate-400 font-medium mb-1">Opening Balance</label>
                    <input type="number" step="0.01" name="opening_balance" value="{{ old('opening_balance', '0.00') }}" class="w-full rounded-lg border border-slate-800 bg-slate-900/70 px-3 py-2 text-slate-100 focus:border-indigo-500 focus:ring-indigo-500" />
                </div>
                <div>
                    <label class="block text-slate-400 font-medium mb-1">Sort Order</label>
                    <input type="number" name="sort_order" value="{{ old('sort_order', 0) }}" class="w-full rounded-lg border border-slate-800 bg-slate-900/70 px-3 py-2 text-slate-100 focus:border-indigo-500 focus:ring-indigo-500" />
                </div>
            </div>

            <div>
                <label class="block text-slate-400 font-medium mb-1">Description / Notes</label>
                <textarea name="description" placeholder="Optional notes regarding the purpose or usage of this ledger account..." class="w-full rounded-lg border border-slate-800 bg-slate-900/70 px-3 py-2 text-slate-100 placeholder:text-slate-600 focus:border-indigo-500 focus:ring-indigo-500" rows="3">{{ old('description') }}</textarea>
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-800">
                <a href="{{ route('admin.accounts.index') }}" class="rounded-full border border-slate-700 px-4 py-2 text-xs text-slate-300 hover:text-white transition">Cancel</a>
                <button type="submit" class="rounded-full bg-indigo-500 px-5 py-2 text-xs font-medium text-white hover:bg-indigo-600 shadow-md shadow-indigo-500/20 transition">Create Account</button>
            </div>
        </form>
    </div>
@endsection
