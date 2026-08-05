{{--
  Extra campaign audience filters.
  Include inside the multi-filter accordion block (not one-off email mode):

    @include('admin.partials.campaign_audience_filters_extra')

  Parent Alpine component must expose:
    requireEmail, hasVsc (''|'true'|'false'), mileageMin, mileageMax, excludeWholesalers
  See patches/INTEGRATION.md for Alpine state + payload wiring.
--}}
<div class="rounded-lg overflow-hidden mt-2" x-show="!singleCustomerFormVisible">
    <button type="button"
        class="flex w-full items-center justify-between gap-4 bg-[var(--primary)] text-[var(--primary-light)] p-4 text-left font-medium"
        x-on:click="extraFiltersOpen = !extraFiltersOpen"
        x-bind:aria-expanded="extraFiltersOpen ? 'true' : 'false'">
        Additional audience filters
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke="currentColor"
            class="size-5 shrink-0 transition" x-bind:class="extraFiltersOpen ? 'rotate-180' : ''">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
        </svg>
    </button>

    <div class="p-4 text-sm bg-white border border-t-0 border-gray-200 space-y-4" x-show="extraFiltersOpen" x-cloak>
        <label class="flex items-center gap-2 cursor-pointer">
            <input type="checkbox" class="w-4 h-4 rounded border-gray-300" x-model="requireEmail">
            <span class="font-medium text-gray-900">Require email address</span>
        </label>

        <div>
            <label class="block text-sm font-medium text-gray-900 mb-1">Vehicle service contract (VSC)</label>
            <select x-model="hasVsc"
                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500">
                <option value="">Any</option>
                <option value="true">Has VSC</option>
                <option value="false">No VSC</option>
            </select>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-900 mb-1">Mileage min</label>
                <input type="number" min="0" x-model="mileageMin"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500"
                    placeholder="e.g. 30000">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-900 mb-1">Mileage max</label>
                <input type="number" min="0" x-model="mileageMax"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500"
                    placeholder="e.g. 85000">
            </div>
        </div>

        <label class="flex items-center gap-2 cursor-pointer">
            <input type="checkbox" class="w-4 h-4 rounded border-gray-300" x-model="excludeWholesalers">
            <span class="font-medium text-gray-900">Exclude wholesalers (&gt;3 purchases in any year)</span>
        </label>
    </div>
</div>
