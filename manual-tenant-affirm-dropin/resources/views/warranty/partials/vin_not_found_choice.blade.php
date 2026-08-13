{{--
  Include on input_vin when VIN is missing (to_choice_form).
  Parent Alpine must expose: currentForm, choiceCopy, missingVin, goManualEntry(), goContactForm()

  @include('warranty.partials.vin_not_found_choice')
--}}
@php($c = config('manual_onboard.copy'))
<div x-show="currentForm === 'choiceForm'" x-cloak class="w-full max-w-2xl mx-auto">
    <div class="bg-white rounded-2xl shadow-lg p-6 md:p-8">
        <h2 class="text-xl md:text-2xl font-bold text-gray-900"
            x-text="choiceCopy.choice_title || @js($c['choice_title'])"></h2>
        <p class="mt-2 text-gray-600"
            x-text="choiceCopy.choice_subtitle || @js($c['choice_subtitle'])"></p>

        <p class="mt-3 text-sm text-gray-500" x-show="missingVin">
            VIN entered: <span class="font-mono font-semibold text-gray-800" x-text="missingVin"></span>
        </p>

        <div class="mt-6 grid grid-cols-1 gap-4">
            {{-- Buy now --}}
            <button type="button" x-on:click="goManualEntry()"
                class="text-left border-2 border-[var(--primary)] rounded-xl p-5 hover:bg-gray-50 transition">
                <div class="font-bold text-gray-900 text-lg"
                    x-text="choiceCopy.buy_title || @js($c['buy_title'])"></div>
                <p class="mt-1 text-sm text-gray-600"
                    x-text="choiceCopy.buy_intro || @js($c['buy_intro'])"></p>
                <p class="mt-3 text-xs font-semibold uppercase tracking-wide text-gray-500">What happens next</p>
                <ul class="mt-2 space-y-1.5 text-sm text-gray-700 list-disc list-inside">
                    <template x-for="(bullet, idx) in (choiceCopy.buy_bullets || @js($c['buy_bullets']))" :key="idx">
                        <li x-text="bullet"></li>
                    </template>
                </ul>
                <span class="inline-block mt-4 text-sm font-semibold text-[var(--primary)]"
                    x-text="choiceCopy.buy_cta || @js($c['buy_cta'])"></span>
            </button>

            {{-- Contact --}}
            <button type="button" x-on:click="goContactForm()"
                class="text-left border border-gray-300 rounded-xl p-5 hover:bg-gray-50 transition">
                <div class="font-bold text-gray-900 text-lg"
                    x-text="choiceCopy.contact_title || @js($c['contact_title'])"></div>
                <p class="mt-1 text-sm text-gray-600"
                    x-text="choiceCopy.contact_intro || @js($c['contact_intro'])"></p>
                <span class="inline-block mt-4 text-sm font-semibold text-gray-700"
                    x-text="choiceCopy.contact_cta || @js($c['contact_cta'])"></span>
            </button>
        </div>

        <button type="button" class="mt-6 text-sm text-gray-500 underline" x-on:click="currentForm = 'vinForm'">
            Try a different VIN
        </button>
    </div>
</div>
