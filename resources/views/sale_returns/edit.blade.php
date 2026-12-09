<x-app-layout>
    <x-slot name="header">Edit Return</x-slot>

    <div class="space-y-5">

        <nav class="flex flex-wrap items-center gap-1.5 text-xs text-gray-400">
            <a href="{{ route('sale-returns.index') }}" class="hover:text-gray-600 transition">Sale Returns</a>
            <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M9 18l6-6-6-6"/>
            </svg>
            <span class="text-gray-600 break-all">{{ $saleReturn->reference }}</span>
        </nav>

        <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#130f55] via-[#3726b0] to-[#2563eb] text-white p-5 sm:p-6 shadow-lg shadow-indigo-900/10">
            <div class="absolute -right-10 -top-12 w-40 h-40 rounded-full bg-white/10 blur-2xl"></div>
            <div class="absolute right-24 -bottom-16 w-48 h-48 rounded-full bg-violet-300/20 blur-3xl"></div>
            <div class="relative flex flex-col sm:flex-row sm:items-end justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-[11px] uppercase tracking-widest text-violet-200/90 font-semibold">Sale Return</p>
                    <h2 class="mt-1 text-2xl sm:text-3xl font-semibold tracking-tight">Edit Return</h2>
                    <p class="mt-2 text-sm text-white/75">
                        @if($saleReturn->sale)
                            From sale {{ $saleReturn->sale->reference }}
                        @else
                            Not linked to a sale
                        @endif
                        @if($saleReturn->customer)
                            · {{ $saleReturn->customer->full_name }}
                        @endif
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <span class="inline-flex items-center h-7 px-2.5 rounded-full border text-xs font-semibold bg-white/10 text-white border-white/20">
                        {{ ucfirst($saleReturn->return_status) }}
                    </span>
                    <span class="inline-flex items-center gap-1.5 h-9 px-3 rounded-xl bg-white/10 border border-white/20 text-sm font-mono font-semibold backdrop-blur">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/>
                        </svg>
                        {{ $saleReturn->reference }}
                    </span>
                </div>
            </div>
        </div>

        @if($errors->any())
            <div class="flex items-start gap-2.5 px-4 py-3 text-sm text-red-700 bg-red-50 border border-red-200 rounded-2xl">
                <svg class="w-4 h-4 mt-0.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        <form method="POST" action="{{ route('sale-returns.update', $saleReturn) }}" class="space-y-5" data-single-submit>
            @csrf
            @method('PUT')

            @include('sale_returns._form', [
                'saleReturn' => $saleReturn,
                'sale' => $saleReturn->sale ?? null,
            ])

            <div class="sticky bottom-3 z-20 flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-4 py-3 bg-white/90 backdrop-blur border border-gray-200 rounded-2xl shadow-lg shadow-gray-900/5">
                <p class="hidden sm:block text-xs text-gray-400">Saving re-applies stock and customer balance for approved returns.</p>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center gap-2.5">
                    <a
                        href="{{ route('sale-returns.index') }}"
                        class="h-10 px-4 inline-flex items-center justify-center text-sm font-medium text-gray-600 bg-white border border-gray-200 rounded-xl hover:bg-gray-50 transition w-full sm:w-auto"
                    >
                        Cancel
                    </a>

                    <button
                        type="submit"
                        data-loading-text="Updating..."
                        class="h-10 px-5 inline-flex items-center justify-center gap-2 text-sm font-semibold text-white bg-gradient-to-r from-[#3726b0] to-[#2563eb] rounded-xl shadow-md shadow-indigo-500/25 hover:from-[#2e1f99] hover:to-[#1d4ed8] focus:outline-none focus:ring-4 focus:ring-indigo-500/20 transition w-full sm:w-auto disabled:opacity-60 disabled:cursor-not-allowed"
                    >
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path d="M5 13l4 4L19 7"/>
                        </svg>
                        Update Return
                    </button>
                </div>
            </div>
        </form>

    </div>

    @include('sales._single_submit')
</x-app-layout>
