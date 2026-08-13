{{--
  Admin partial: Affirm authorizations waiting for partner assignment + capture.
  Include on an admin orders page and wire Alpine + axios (see INTEGRATION.md).
--}}
<div x-data="affirmAuthorizedOrders()" x-init="load()" class="bg-white rounded-xl shadow p-6">
    <div class="flex items-center justify-between gap-3 mb-4">
        <div>
            <h2 class="text-lg font-bold text-gray-900">Affirm holds awaiting capture</h2>
            <p class="text-sm text-gray-600">Authorized today — capture only after a partner dealership is assigned.</p>
        </div>
        <button type="button" class="px-3 py-2 text-sm rounded bg-gray-100 hover:bg-gray-200" x-on:click="load()">
            Refresh
        </button>
    </div>

    <p class="text-sm text-red-600" x-show="error" x-text="error"></p>
    <p class="text-sm text-gray-500" x-show="loading">Loading…</p>

    <div class="overflow-x-auto" x-show="!loading">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-left">
                <tr>
                    <th class="p-2">Order</th>
                    <th class="p-2">Customer</th>
                    <th class="p-2">VIN</th>
                    <th class="p-2">Amount</th>
                    <th class="p-2">Tenant</th>
                    <th class="p-2">Actions</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="row in rows" :key="row.id">
                    <tr class="border-t">
                        <td class="p-2" x-text="row.id"></td>
                        <td class="p-2">
                            <div x-text="row.vehicle?.customer?.name || '—'"></div>
                            <div class="text-xs text-gray-500" x-text="row.vehicle?.customer?.email || ''"></div>
                        </td>
                        <td class="p-2 font-mono text-xs" x-text="row.vehicle?.vin || '—'"></td>
                        <td class="p-2" x-text="'$' + Number(row.amount || 0).toFixed(2)"></td>
                        <td class="p-2" x-text="row.tenant?.name || row.tenant_id"></td>
                        <td class="p-2 space-x-2">
                            <button type="button"
                                class="px-3 py-1 rounded bg-green-600 text-white text-xs"
                                :disabled="busyId === row.id"
                                x-on:click="capture(row.id)">Capture</button>
                            <button type="button"
                                class="px-3 py-1 rounded bg-gray-200 text-xs"
                                :disabled="busyId === row.id"
                                x-on:click="voidAuth(row.id)">Void</button>
                        </td>
                    </tr>
                </template>
                <tr x-show="!rows.length">
                    <td colspan="6" class="p-4 text-gray-500">No authorized Affirm holds right now.</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<script>
function affirmAuthorizedOrders() {
    return {
        rows: [],
        loading: false,
        busyId: null,
        error: '',
        async load() {
            this.loading = true;
            this.error = '';
            try {
                const { data } = await axios.get('/admin/api/affirm-authorized-orders');
                this.rows = data?.data || [];
            } catch (e) {
                this.error = e?.response?.data?.message || e.message;
            } finally {
                this.loading = false;
            }
        },
        async capture(id) {
            if (!confirm('Capture this Affirm authorization? Funds will be drawn after partner assignment.')) return;
            this.busyId = id;
            try {
                const { data } = await axios.post(`/admin/api/orders/${id}/capture-affirm`);
                alert(data?.message || 'Capture submitted');
                await this.load();
            } catch (e) {
                alert(e?.response?.data?.message || e.message);
            } finally {
                this.busyId = null;
            }
        },
        async voidAuth(id) {
            if (!confirm('Void this authorization? The customer will not be charged.')) return;
            this.busyId = id;
            try {
                const { data } = await axios.post(`/admin/api/orders/${id}/void-affirm`);
                alert(data?.message || 'Voided');
                await this.load();
            } catch (e) {
                alert(e?.response?.data?.message || e.message);
            } finally {
                this.busyId = null;
            }
        }
    }
}
</script>
