{{--
  Admin: Affirm-authorized Direct purchases — assign partner (reassign + capture + complete).
  Include: @include('admin.partials.affirm_authorized_orders')
--}}
<div x-data="affirmAuthorizedOrders()" x-init="init()" class="bg-white rounded-xl shadow p-6">
    <div class="flex items-center justify-between gap-3 mb-4 flex-wrap">
        <div>
            <h2 class="text-lg font-bold text-gray-900">Awaiting partner assignment</h2>
            <p class="text-sm text-gray-600">
                Payment is authorized. Pick a dealership to assign the purchase — that completes capture and fulfillment.
            </p>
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
                    <th class="p-2">VIN / Vehicle</th>
                    <th class="p-2">Amount</th>
                    <th class="p-2">Current tenant</th>
                    <th class="p-2 min-w-[220px]">Assign partner dealership</th>
                    <th class="p-2">Actions</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="row in rows" :key="row.id">
                    <tr class="border-t align-top">
                        <td class="p-2" x-text="row.id"></td>
                        <td class="p-2">
                            <div x-text="row.vehicle?.customer?.name || '—'"></div>
                            <div class="text-xs text-gray-500" x-text="row.vehicle?.customer?.email || ''"></div>
                            <div class="text-xs text-gray-500" x-text="row.vehicle?.customer?.phone || ''"></div>
                        </td>
                        <td class="p-2">
                            <div class="font-mono text-xs" x-text="row.vehicle?.vin || '—'"></div>
                            <div class="text-xs text-gray-600"
                                x-text="[row.vehicle?.year, row.vehicle?.make, row.vehicle?.model].filter(Boolean).join(' ')"></div>
                        </td>
                        <td class="p-2" x-text="'$' + Number(row.amount || 0).toFixed(2)"></td>
                        <td class="p-2" x-text="row.tenant?.name || row.tenant_id"></td>
                        <td class="p-2">
                            <select class="w-full border rounded px-2 py-1.5 text-sm"
                                x-model="selectedTenant[row.id]">
                                <option value="">Select dealership…</option>
                                <template x-for="t in dealerships" :key="t.id">
                                    <option :value="t.id" x-text="t.name + ' (' + t.domain + ')'"
                                        :disabled="Number(t.id) === Number(row.tenant_id)"></option>
                                </template>
                            </select>
                        </td>
                        <td class="p-2 space-y-2">
                            <button type="button"
                                class="w-full px-3 py-1.5 rounded bg-[var(--primary,#2563eb)] text-white text-xs font-semibold"
                                :disabled="busyId === row.id || !selectedTenant[row.id]"
                                x-on:click="assignPartner(row)">
                                Assign &amp; complete
                            </button>
                            <button type="button"
                                class="w-full px-3 py-1.5 rounded bg-gray-200 text-xs"
                                :disabled="busyId === row.id"
                                x-on:click="voidAuth(row.id)">
                                Void auth
                            </button>
                        </td>
                    </tr>
                </template>
                <tr x-show="!rows.length">
                    <td colspan="7" class="p-4 text-gray-500">No authorized purchases waiting for a partner.</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<script>
function affirmAuthorizedOrders() {
    return {
        rows: [],
        dealerships: [],
        selectedTenant: {},
        loading: false,
        busyId: null,
        error: '',
        async init() {
            await Promise.all([this.loadDealerships(), this.load()]);
        },
        async loadDealerships() {
            try {
                const { data } = await axios.get('/admin/api/partner-dealerships', {
                    params: { exclude_direct: 1 }
                });
                this.dealerships = data?.data || [];
            } catch (e) {
                this.error = e?.response?.data?.message || e.message;
            }
        },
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
        async assignPartner(row) {
            const tenantId = this.selectedTenant[row.id];
            if (!tenantId) {
                alert('Select a partner dealership first.');
                return;
            }
            const dealer = this.dealerships.find(d => String(d.id) === String(tenantId));
            const name = dealer ? dealer.name : ('tenant #' + tenantId);
            if (!confirm(
                `Assign this purchase to ${name}?\n\nThis will:\n• Move the customer & vehicle to that dealership\n• Capture the Affirm authorization (draw funds)\n• Complete the purchase`
            )) return;

            this.busyId = row.id;
            try {
                const { data } = await axios.post(`/admin/api/orders/${row.id}/assign-partner`, {
                    tenant_id: Number(tenantId),
                });
                alert(data?.message || 'Assigned and completed.');
                delete this.selectedTenant[row.id];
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
