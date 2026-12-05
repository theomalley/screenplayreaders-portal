<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Settings</h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">

            @include('settings._nav')
            @include('settings.services._nav')

            <div class="space-y-6">

            @if(session('success'))
                <div class="bg-green-50 border border-green-200 rounded-lg px-4 py-3 text-sm text-green-700">
                    {{ session('success') }}
                </div>
            @endif

            {{-- Assignment Delay --}}
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                <h3 class="text-sm font-semibold text-gray-800 mb-1">Assignment Delay</h3>
                <p class="text-xs text-gray-500 mb-4">
                    Slows down how quickly a reader can pick up another assignment right after finishing one.
                    Based on how many assignments a reader has completed (sent to QC) within the lookback window
                    below, a newly-available assignment stays hidden from them — and they aren't notified about
                    it — until their tier's delay elapses. Never applies to admins or editors.
                </p>
                <form method="POST" action="{{ route('settings.assignment-delay') }}">
                    @csrf
                    @method('PATCH')
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="hidden" name="assignment_delay_enabled" value="0" />
                        <input type="checkbox" name="assignment_delay_enabled" value="1"
                               {{ $assignmentDelaySettings['enabled'] ? 'checked' : '' }}
                               class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" />
                        <span class="text-sm text-gray-700">Assignment delay enabled</span>
                    </label>

                    <div class="mt-4 pt-4 border-t border-gray-100">
                        <x-input-label value="Lookback window (minutes)" />
                        <p class="text-xs text-gray-500 mb-2">
                            How far back to count a reader's completed assignments. Shared by every tier below.
                        </p>
                        <input type="number" name="lookback_minutes"
                               value="{{ old('lookback_minutes', $assignmentDelaySettings['lookback_minutes']) }}"
                               min="1" max="43200" step="1"
                               class="w-24 border-gray-300 rounded-md shadow-sm text-sm focus:ring-indigo-500 focus:border-indigo-500" />
                        <x-input-error :messages="$errors->get('lookback_minutes')" class="mt-1" />
                    </div>

                    <label class="flex items-center gap-3 cursor-pointer mt-4 pt-4 border-t border-gray-100">
                        <input type="hidden" name="assignment_delay_rush_exempt" value="0" />
                        <input type="checkbox" name="assignment_delay_rush_exempt" value="1"
                               {{ $assignmentDelaySettings['rush_exempt'] ? 'checked' : '' }}
                               class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" />
                        <span class="text-sm text-gray-700">Exempt rush assignments from this delay</span>
                    </label>

                    <div class="mt-3">
                        <x-primary-button>Save</x-primary-button>
                    </div>
                </form>
            </div>

            @if($isAdmin)

            {{-- Assignment Delay Tiers --}}
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6"
                 x-data="{
                     tiers: {{ Js::from($assignmentDelayTiers->map(fn($t) => [
                         'id'                   => $t->id,
                         'min_completed_count'  => $t->min_completed_count,
                         'delay_minutes'        => $t->delay_minutes,
                     ])->values()) }},
                     addTier() {
                         this.tiers.push({ id: null, min_completed_count: 1, delay_minutes: 60 });
                         this.$nextTick(() => {
                             const inputs = this.$el.querySelectorAll('input[name*=\'[min_completed_count]\']');
                             inputs[inputs.length - 1]?.focus();
                         });
                     },
                     removeTier(idx) {
                         this.tiers.splice(idx, 1);
                     }
                 }">
                <h3 class="text-sm font-semibold text-gray-800 mb-1">Delay Tiers</h3>
                <p class="text-xs text-gray-500 mb-4">
                    If a reader has completed at least this many assignments within the lookback window above,
                    they wait this many minutes before a new assignment becomes visible/notified to them. When a
                    reader qualifies for more than one tier, the highest-threshold tier they qualify for wins.
                </p>

                <form method="POST" action="{{ route('settings.assignment-delay-tiers') }}">
                    @csrf
                    @method('PATCH')

                    <x-input-error :messages="$errors->get('tiers')" class="mb-2" />

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-xs text-gray-500 uppercase tracking-wide border-b border-gray-100">
                                    <th class="text-center py-2 px-2 font-medium w-56">Completed Assignments (in window) &ge;</th>
                                    <th class="text-center py-2 px-2 font-medium w-32">Delay (minutes)</th>
                                    <th class="w-10"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(tier, idx) in tiers" :key="idx">
                                    <tr class="border-b border-gray-50">
                                        <td class="py-2 px-2">
                                            <input type="hidden" :name="'tiers[' + idx + '][id]'" :value="tier.id">
                                            <input type="number" :name="'tiers[' + idx + '][min_completed_count]'" x-model="tier.min_completed_count"
                                                   min="0" max="1000" step="1" required
                                                   class="w-full text-center text-sm border border-gray-300 rounded px-2 py-1 focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                        </td>
                                        <td class="py-2 px-2">
                                            <input type="number" :name="'tiers[' + idx + '][delay_minutes]'" x-model="tier.delay_minutes"
                                                   min="0" max="43200" step="1" required
                                                   class="w-full text-center text-sm border border-gray-300 rounded px-2 py-1 focus:outline-none focus:ring-1 focus:ring-indigo-400">
                                        </td>
                                        <td class="py-2 px-2 text-center">
                                            <button type="button" @click="removeTier(idx)"
                                                    class="text-gray-400 hover:text-red-500 transition-colors" title="Remove">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                                </svg>
                                            </button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div class="flex items-center justify-between mt-4">
                        <button type="button" @click="addTier()"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm text-indigo-600 border border-indigo-300 rounded-md hover:bg-indigo-50 transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                            </svg>
                            Add tier
                        </button>
                        <x-primary-button>Save Tiers</x-primary-button>
                    </div>
                </form>
            </div>

            @endif
            </div>
        </div>
    </div>
</x-app-layout>
