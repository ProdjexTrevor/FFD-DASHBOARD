@extends('warranty.layout.landing_page')

@section('content')
@php($c = $copy ?? config('manual_onboard.copy'))
<div class="min-h-screen py-10 px-4" style="background: var(--page-bg, #f8fafc)">
    <div class="max-w-2xl mx-auto bg-white rounded-2xl shadow-lg p-6 md:p-8"
        x-data="manualEntryForm(@js([
            'tenantDomain' => $tenant->domain,
            'vin' => $vin ?? '',
            'copy' => $c,
        ]))">
        <h1 class="text-2xl font-bold text-gray-900" x-text="copy.manual_page_title"></h1>
        <p class="mt-2 text-gray-600" x-text="copy.manual_page_intro"></p>

        <div class="mt-4 rounded-lg bg-amber-50 border border-amber-200 p-4 text-sm text-amber-900">
            <p class="font-semibold">Before you continue</p>
            <ul class="mt-2 list-disc list-inside space-y-1">
                <template x-for="(b, i) in copy.buy_bullets" :key="i">
                    <li x-text="b"></li>
                </template>
            </ul>
        </div>

        <form class="mt-6 space-y-4" x-on:submit.prevent="submit()">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">First name</label>
                    <input class="w-full border rounded-lg px-3 py-2" x-model="form.first_name" required>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Last name</label>
                    <input class="w-full border rounded-lg px-3 py-2" x-model="form.last_name" required>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Email</label>
                <input type="email" class="w-full border rounded-lg px-3 py-2" x-model="form.email" required>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Phone</label>
                <input class="w-full border rounded-lg px-3 py-2" x-model="form.phone" required>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Street address</label>
                <input class="w-full border rounded-lg px-3 py-2" x-model="form.address" required>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">City</label>
                    <input class="w-full border rounded-lg px-3 py-2" x-model="form.city" required>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">State</label>
                    <input class="w-full border rounded-lg px-3 py-2" x-model="form.state" required>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">ZIP</label>
                    <input class="w-full border rounded-lg px-3 py-2" x-model="form.zip" required>
                </div>
            </div>

            <hr class="my-2">

            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">VIN (optional if you don't have it)</label>
                <input class="w-full border rounded-lg px-3 py-2 font-mono uppercase" maxlength="17"
                    x-model="form.vin" placeholder="17 characters">
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Year</label>
                    <input type="number" class="w-full border rounded-lg px-3 py-2" x-model="form.year" required>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Make</label>
                    <input class="w-full border rounded-lg px-3 py-2" x-model="form.make" required>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Model</label>
                    <input class="w-full border rounded-lg px-3 py-2" x-model="form.model" required>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Trim (optional)</label>
                    <input class="w-full border rounded-lg px-3 py-2" x-model="form.trim">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Current mileage</label>
                    <input type="number" class="w-full border rounded-lg px-3 py-2" x-model="form.last_mileage" required>
                </div>
            </div>

            <hr class="my-2">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Create password</label>
                    <input type="password" class="w-full border rounded-lg px-3 py-2" x-model="form.password" required minlength="6">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Confirm password</label>
                    <input type="password" class="w-full border rounded-lg px-3 py-2" x-model="form.password_confirmation" required>
                </div>
            </div>

            <p class="text-red-600 text-sm" x-show="error" x-text="error"></p>

            <button type="submit" :disabled="loading"
                class="w-full mt-2 py-3 rounded-lg font-semibold text-white bg-[var(--primary)] hover:opacity-90 disabled:opacity-50">
                <span x-show="!loading">Save & continue to coverage</span>
                <span x-show="loading">Saving...</span>
            </button>
        </form>
    </div>
</div>

<script>
function manualEntryForm(boot) {
    return {
        copy: boot.copy || {},
        tenantDomain: boot.tenantDomain,
        loading: false,
        error: '',
        form: {
            first_name: '',
            last_name: '',
            email: '',
            phone: '',
            address: '',
            city: '',
            state: '',
            zip: '',
            vin: boot.vin || '',
            year: '',
            make: '',
            model: '',
            trim: '',
            last_mileage: '',
            password: '',
            password_confirmation: '',
        },
        async submit() {
            this.loading = true;
            this.error = '';
            try {
                const { data } = await axios.post(`/${this.tenantDomain}/api/manual-onboard`, this.form);
                if (data?.success && data.redirect_url) {
                    window.location.href = data.redirect_url;
                    return;
                }
                this.error = data?.message || 'Something went wrong.';
            } catch (e) {
                this.error = e?.response?.data?.message || e.message || 'Something went wrong.';
            } finally {
                this.loading = false;
            }
        }
    }
}
</script>
@endsection
