/**
 * Paste helpers into input_vin.blade.php Alpine `stepOne()` object.
 * See patches/INTEGRATION.md for exact placement.
 */

// Add to Alpine data():
/*
    choiceCopy: @json(config('manual_onboard.copy')),
    missingVin: '',
    directTenantDomain: @json(config('manual_onboard.direct_tenant_domain', 'fdd-direct')),
*/

// In submitVin success branch, replace to_lead_form-only with:
/*
    if (data.to_choice_form) {
        this.missingVin = this.vin || this.form?.vin || '';
        this.currentForm = 'choiceForm';
        return;
    }
    if (data.to_lead_form) {
        this.currentForm = 'leadForm';
        return;
    }
*/

// Methods:
/*
    goManualEntry() {
        const vin = (this.missingVin || '').toUpperCase();
        const q = vin ? `?vin=${encodeURIComponent(vin)}` : '';
        window.location.href = `/${this.directTenantDomain}/warranty/manual-entry${q}`;
    },
    goContactForm() {
        this.currentForm = 'leadForm';
    },
*/
