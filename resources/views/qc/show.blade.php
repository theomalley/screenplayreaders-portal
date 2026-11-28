<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-4">
            <a href="{{ route('qc.index') }}" class="text-gray-400 hover:text-gray-600">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                </svg>
            </a>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                QC Review — #{{ $assignment->order_number }}
                @if($assignment->status === \App\Models\Assignment::STATUS_NEEDS_ATTENTION)
                    <span class="ml-2 inline-flex items-center px-1.5 py-0.5 rounded text-xs font-bold bg-orange-100 text-orange-700 tracking-wide">NEEDS ATTENTION</span>
                    @if($assignment->video_consulting_needs_attention_reason === 'no_show_reported_by_reader')
                        <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-xs font-bold bg-red-100 text-red-700 tracking-wide">NO-SHOW REPORTED</span>
                    @elseif($assignment->video_consulting_needs_attention_reason === 'reschedule_deadline_expired')
                        <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-xs font-bold bg-amber-100 text-amber-800 tracking-wide">RESCHEDULE EXPIRED</span>
                    @endif
                @endif
                @if($assignment->rush)
                    <span class="ml-2 text-sm font-bold text-amber-600 uppercase tracking-wide">Rush</span>
                @endif
                @if($assignment->is_test)
                    <span class="ml-2 inline-flex items-center px-1.5 py-0.5 rounded text-xs font-bold bg-amber-200 text-amber-800 tracking-wide">TEST</span>
                @endif
            </h2>
        </div>
    </x-slot>

    <div class="py-6" x-data="{
        editOpen: false,
        sendBackOpen: false,
        approving: false,
        notes: '',
        checked: {},
        toggleReply(idx, body) {
            if (this.checked[idx]) {
                // Remove the inserted text
                const sep = '\n\n';
                let n = this.notes;
                // Try removing with leading separator first, then trailing
                if (n.includes(sep + body)) {
                    n = n.replace(sep + body, '');
                } else if (n.includes(body + sep)) {
                    n = n.replace(body + sep, '');
                } else {
                    n = n.replace(body, '');
                }
                this.notes = n.trimStart();
                delete this.checked[idx];
            } else {
                this.notes = this.notes.trimEnd()
                    ? this.notes.trimEnd() + '\n\n' + body
                    : body;
                this.checked[idx] = true;
            }
        }
    }">

        {{-- "Please wait" overlay shown while the assignment is approved (PDF generation +
             HelpScout draft creation can take several seconds for the last reader on an order) --}}
        <div x-show="approving" x-cloak
             class="fixed inset-0 z-[100] flex items-center justify-center bg-black/40">
            <div class="bg-white rounded-lg shadow-xl px-6 py-5 w-72">
                <p class="text-sm font-medium text-gray-700 mb-3 text-center">Approving — generating PDFs and HelpScout draft if needed…</p>
                <div class="h-2 w-full bg-gray-200 rounded-full overflow-hidden">
                    <div class="h-full w-1/3 bg-indigo-600 rounded-full sr-progress-indeterminate"></div>
                </div>
            </div>
        </div>

        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-5">

            {{-- Flash messages --}}
            @if(session('success'))
                <div class="bg-green-50 border border-green-200 rounded-lg px-4 py-3 text-sm text-green-700">
                    {{ session('success') }}
                </div>
            @endif
            @if(session('error'))
                <div class="bg-red-50 border border-red-200 rounded-lg px-4 py-3 text-sm text-red-700">
                    {{ session('error') }}
                </div>
            @endif

            {{-- Assignment metadata --}}
            @php
                $typeLabels = [
                    'script_coverage'   => 'Script Coverage',
                    'notes_only'        => 'Notes-Only Coverage',
                    'deep_dive'         => 'Advanced Script Coverage',
                    'short'             => 'Short Coverage',
                    'budget'            => 'Budget Coverage',
                    'book'              => 'Book Coverage',
                    'coverage'          => 'Coverage',
                    'development_notes' => 'Development Notes',
                ];
                $typeDisplay = $typeLabels[$assignment->assignment_type] ?? ucfirst(str_replace('_', ' ', $assignment->assignment_type ?? '—'));
                if ($assignment->vendor === 'wd') {
                    $typeDisplay = 'WD ' . $typeDisplay;
                }
            @endphp
            <div class="bg-indigo-50 border border-indigo-200 rounded-lg p-4 grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
                <div><span class="text-indigo-500 font-medium block">Script</span>{{ $assignment->script_title }}</div>
                <div><span class="text-indigo-500 font-medium block">Writer</span>{{ $assignment->writer_name }}</div>
                <div><span class="text-indigo-500 font-medium block">Pages</span>{{ $assignment->page_count }}</div>
                <div><span class="text-indigo-500 font-medium block">Type</span>{{ $typeDisplay }}</div>
                <div><span class="text-indigo-500 font-medium block">Reader</span>{{ $assignment->assignedReader?->readerProfile?->initials ?? '—' }}</div>
                <div><span class="text-indigo-500 font-medium block">Submitted</span>{{ $assignment->submitted_at?->format('M j, Y') ?? '—' }}</div>
                <div><span class="text-indigo-500 font-medium block">Rate</span>${{ number_format($assignment->pay_rate, 2) }}</div>
                <div><span class="text-indigo-500 font-medium block">Order</span><span class="font-mono">{{ $assignment->order_number }}</span></div>
            </div>

            @if($assignment->status === \App\Models\Assignment::STATUS_NEEDS_ATTENTION && $assignment->needs_attention_notes)
                <div class="bg-orange-50 border border-orange-200 rounded-lg p-4 text-sm text-orange-800">
                    <span class="font-medium block mb-1">Notes sent to reader</span>
                    {{ $assignment->needs_attention_notes }}
                </div>
            @endif

            @if($assignment->customer_focus_categories || $assignment->customer_focus_notes || $assignment->customer_focus_exclude_notes)
                <div class="bg-indigo-50 border border-indigo-200 rounded-lg p-4 text-sm text-indigo-900">
                    <span class="font-medium block mb-1">Customer's Focus Notes</span>
                    @if($assignment->customer_focus_categories)
                        <p class="mb-1"><span class="font-medium">Categories:</span> {{ implode(', ', $assignment->customer_focus_categories) }}</p>
                    @endif
                    @if($assignment->customer_focus_notes)
                        <p class="mb-1">{{ $assignment->customer_focus_notes }}</p>
                    @endif
                    @if($assignment->customer_focus_exclude_notes)
                        <p><span class="font-medium">Please skip:</span> {{ $assignment->customer_focus_exclude_notes }}</p>
                    @endif
                </div>
            @endif

            {{-- Action bar --}}
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4 flex flex-wrap items-center gap-3">

                {{-- Edit in Google Docs --}}
                @if($assignment->drive_coverage_doc_id)
                    <div class="flex flex-col items-start gap-0.5">
                        <button type="button" @click="editOpen = true"
                            class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700 rounded-md transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                            Edit Coverage Doc
                        </button>
                        <span class="text-[10px] text-gray-400 pl-1">Must be logged into Google</span>
                    </div>
                @else
                    <span class="px-4 py-2 text-sm text-gray-400 bg-gray-50 border border-gray-200 rounded-md">No doc available</span>
                @endif

                {{-- Regenerate PDF (also submitted programmatically by the overlay) --}}
                @if($assignment->drive_coverage_doc_id)
                    <form id="regenerate-form" method="POST" action="{{ route('qc.regenerate-pdf', $assignment) }}">
                        @csrf
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 hover:bg-gray-50 rounded-md transition-colors">
                            <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                            </svg>
                            Generate New PDF
                        </button>
                    </form>
                @endif

                <div class="flex-1"></div>

                {{-- Send Back to Reader (only from the QC queue — an already-returned coverage is sent back via re-editing the notes below). Not applicable to video consulting — there's no "revise and resubmit" for a call recording. --}}
                @if($assignment->status === \App\Models\Assignment::STATUS_QC && $assignment->assignment_type !== \App\Models\Assignment::TYPE_VIDEO_CONSULTING)
                    <button type="button" @click="sendBackOpen = true"
                        class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium text-white bg-orange-500 hover:bg-orange-600 rounded-md transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/>
                        </svg>
                        Send Back to Reader
                    </button>
                @endif

                {{-- Video consulting Needs Attention (no-show report / expired reschedule offer): confirm or dismiss instead of Approve --}}
                @if($assignment->assignment_type === \App\Models\Assignment::TYPE_VIDEO_CONSULTING && $assignment->status === \App\Models\Assignment::STATUS_NEEDS_ATTENTION)
                    <form method="POST" action="{{ route('video-consulting-booking.no-show.dismiss', $assignment) }}">
                        @csrf
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 hover:bg-gray-50 rounded-md transition-colors">
                            Dismiss — Back to Assigned
                        </button>
                    </form>
                    <form method="POST" action="{{ route('video-consulting-booking.no-show.confirm', $assignment) }}">
                        @csrf
                        <button type="submit"
                            onclick="return confirm('Confirm no-show? This cancels the booking and zeroes the reader\'s pay for it. You will still need to update the reader\'s tiers by hand if suspension is warranted.')"
                            class="inline-flex items-center gap-1.5 px-5 py-2 text-sm font-semibold text-white bg-red-600 hover:bg-red-700 rounded-md transition-colors">
                            Confirm No-Show
                        </button>
                    </form>
                @else
                    {{-- Approve (also delivers directly when reviewing/editing a Needs Attention item yourself) --}}
                    <form method="POST" action="{{ route('qc.approve', $assignment) }}"
                        @submit="if (!confirm('Approve #{{ $assignment->order_number }} and mark as complete?')) { $event.preventDefault(); return; } approving = true">
                        @csrf
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 px-5 py-2 text-sm font-semibold text-white bg-green-600 hover:bg-green-700 rounded-md transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                            </svg>
                            {{ $assignment->status === \App\Models\Assignment::STATUS_NEEDS_ATTENTION ? 'Approve & Deliver' : 'Approve' }}
                        </button>
                    </form>
                @endif
            </div>

            {{-- Send Back modal --}}
            <div x-show="sendBackOpen" x-cloak @keydown.escape.window="sendBackOpen = false"
                 class="fixed inset-0 z-50 flex items-center justify-center bg-black/60">
                <div class="bg-white rounded-lg shadow-xl w-full max-w-xl mx-4 p-6 max-h-[90vh] overflow-y-auto">
                    <h3 class="text-lg font-semibold text-gray-900 mb-1">Send Back to Reader</h3>
                    <p class="text-sm text-gray-500 mb-4">The reader will see this assignment under "Needs Attention" and can revise and resubmit their coverage.</p>

                    @if(count($qcSavedReplies) > 0)
                        <div class="mb-4 border border-gray-200 rounded-md overflow-hidden">
                            <div class="px-3 py-2 bg-gray-50 border-b border-gray-200 text-xs font-semibold text-gray-500 uppercase tracking-wide">
                                Quick-insert saved replies
                            </div>
                            <div class="p-3 grid grid-cols-1 gap-1.5 max-h-48 overflow-y-auto">
                                @foreach($qcSavedReplies as $idx => $reply)
                                    <label class="flex items-start gap-2 cursor-pointer group">
                                        <input type="checkbox"
                                               :checked="checked[{{ $idx }}]"
                                               @change="toggleReply({{ $idx }}, {{ Js::from($reply['body']) }})"
                                               class="mt-0.5 shrink-0 rounded border-gray-300 text-orange-500 focus:ring-orange-400 cursor-pointer">
                                        <span class="text-xs text-gray-700 group-hover:text-gray-900 leading-snug">
                                            <span class="font-medium">{{ $reply['name'] }}</span>
                                            <span class="text-gray-400 ml-1">— {{ Str::limit($reply['body'], 60) }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('qc.send-back', $assignment) }}">
                        @csrf
                        <textarea name="notes" rows="6" placeholder="Optional notes for the reader…"
                                  x-model="notes"
                                  class="w-full text-sm border border-gray-300 rounded-md px-3 py-2 resize-none focus:outline-none focus:ring-2 focus:ring-orange-400 focus:border-orange-400"></textarea>
                        <div class="flex items-center justify-end gap-3 mt-4">
                            <button type="button" @click="sendBackOpen = false; notes = ''; checked = {}"
                                    class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 hover:bg-gray-50 rounded-md transition-colors">
                                Cancel
                            </button>
                            <button type="submit"
                                    class="px-5 py-2 text-sm font-semibold text-white bg-orange-500 hover:bg-orange-600 rounded-md transition-colors">
                                Send Back
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Video consulting recording + manual transcript --}}
            @if($assignment->assignment_type === \App\Models\Assignment::TYPE_VIDEO_CONSULTING)
                @php
                    $recordingDeletedFromSpaces = (bool) $assignment->video_consulting_recording_deleted_from_spaces_at;
                    $canPlayRecording = $assignment->video_consulting_recording_path && ! $recordingDeletedFromSpaces;
                @endphp
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-4 py-2 border-b border-gray-100 bg-gray-50 flex items-center justify-between">
                        <span class="text-xs font-medium text-gray-500 uppercase tracking-wide">Call Recording</span>
                        <div class="flex items-center gap-3">
                            @if ($canPlayRecording)
                                <a href="{{ route('assignments.downloadRecording', $assignment) }}"
                                   class="text-xs text-indigo-600 hover:text-indigo-800">Download</a>
                            @endif

                            @if ($assignment->video_consulting_last_recording_id)
                                @if ($assignment->video_consulting_recording_deleted_from_whereby_at)
                                    <span class="text-xs text-gray-400">Deleted from Whereby {{ $assignment->video_consulting_recording_deleted_from_whereby_at->format('M j, Y') }}</span>
                                @else
                                    @can ('deleteWherebyRecording', $assignment)
                                        <form method="POST" action="{{ route('assignments.deleteWherebyRecording', $assignment) }}"
                                              onsubmit="return confirm('Delete this recording from Whereby\'s cloud storage? Your Spaces archive copy is not affected, and this cannot be undone on Whereby\'s side.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-xs text-red-600 hover:text-red-800">Delete from Whereby</button>
                                        </form>
                                    @endcan
                                @endif
                            @endif

                            @if ($assignment->video_consulting_recording_path)
                                @if ($recordingDeletedFromSpaces)
                                    <span class="text-xs text-gray-400">Deleted from Spaces {{ $assignment->video_consulting_recording_deleted_from_spaces_at->format('M j, Y') }}</span>
                                @else
                                    @can ('deleteSpacesRecording', $assignment)
                                        <form method="POST" action="{{ route('assignments.deleteSpacesRecording', $assignment) }}"
                                              onsubmit="return confirm('Delete this recording from Spaces? This is the portal\'s only archive copy — once deleted it cannot be recovered, only (if still present) re-downloaded from Whereby.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-xs text-red-600 hover:text-red-800">Delete from Spaces</button>
                                        </form>
                                    @endcan
                                @endif
                            @endif
                        </div>
                    </div>
                    @if ($canPlayRecording)
                        <video controls class="w-full" style="max-height: 70vh;"
                               src="{{ route('assignments.streamRecording', $assignment) }}">
                        </video>
                        @if ($spacesUsage)
                            <div class="px-4 py-3 border-t border-gray-100">
                                <div class="flex items-center justify-between text-xs text-gray-500 mb-1">
                                    <span>Spaces storage used</span>
                                    <span>{{ $spacesUsage['usedGb'] }} GB of {{ $spacesUsage['limitGb'] }} GB ({{ $spacesUsage['percent'] }}%)</span>
                                </div>
                                <div class="w-full h-1.5 bg-gray-100 rounded-full overflow-hidden">
                                    <div class="h-full {{ $spacesUsage['percent'] >= 90 ? 'bg-red-500' : ($spacesUsage['percent'] >= 75 ? 'bg-amber-500' : 'bg-indigo-500') }}"
                                         style="width: {{ $spacesUsage['percent'] }}%;"></div>
                                </div>
                            </div>
                        @endif
                    @elseif ($recordingDeletedFromSpaces)
                        <div class="px-4 py-3 text-sm text-amber-700 bg-amber-50">
                            Recording deleted from Spaces — no copy left to play back here.
                        </div>
                    @else
                        <div class="px-4 py-3 text-sm text-amber-700 bg-amber-50">
                            No recording yet — it lands here automatically once Whereby finishes processing it.
                        </div>
                    @endif
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-5">
                    <form method="POST" action="{{ route('qc.save-transcript', $assignment) }}" class="space-y-3">
                        @csrf
                        <label class="block text-xs font-medium text-gray-500 uppercase tracking-wide">
                            Transcript
                        </label>
                        <textarea name="transcript" rows="14"
                                  class="block w-full border-gray-300 rounded-md shadow-sm text-sm font-mono focus:border-indigo-500 focus:ring-indigo-500"
                                  placeholder="Paste the call transcript here for review…">{{ old('transcript', $assignment->video_consulting_transcript) }}</textarea>
                        <div class="flex justify-end">
                            <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700 rounded-md transition-colors">
                                Save Transcript
                            </button>
                        </div>
                    </form>
                </div>
            @endif

            {{-- PDF preview (not applicable to video consulting — handled above) --}}
            @if($assignment->assignment_type !== \App\Models\Assignment::TYPE_VIDEO_CONSULTING)
            @if($assignment->drive_coverage_pdf_id)
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                    <div class="flex items-center justify-between px-4 py-2 border-b border-gray-100 bg-gray-50">
                        <span class="text-xs font-medium text-gray-500 uppercase tracking-wide">Draft PDF</span>
                        <a href="https://drive.google.com/file/d/{{ $assignment->drive_coverage_pdf_id }}/view"
                            target="_blank"
                            class="text-xs text-indigo-600 hover:text-indigo-800">
                            Open in Drive ↗
                        </a>
                    </div>
                    <iframe
                        src="{{ route('assignments.streamCoverage', $assignment) }}"
                        class="w-full"
                        style="height: clamp(400px, 75vh, 900px);">
                    </iframe>
                </div>
            @elseif($assignment->drive_coverage_doc_id)
                <div class="bg-amber-50 border border-amber-200 rounded-lg px-4 py-3 text-sm text-amber-700">
                    No PDF generated yet — click <strong>Generate New PDF</strong> above.
                </div>
            @else
                <div class="bg-red-50 border border-red-200 rounded-lg px-4 py-3 text-sm text-red-700">
                    No Google Doc found for this assignment. The coverage doc may have failed to generate — check the logs.
                </div>
            @endif
            @endif


        </div>

        {{-- Full-screen Google Docs editing overlay --}}
        @if($assignment->assignment_type !== \App\Models\Assignment::TYPE_VIDEO_CONSULTING && $assignment->drive_coverage_doc_id)
            <div x-show="editOpen" x-cloak
                class="fixed inset-0 z-50 flex flex-col bg-white">

                {{-- Overlay header --}}
                <div class="flex items-center justify-between px-5 py-3 bg-indigo-700 text-white shrink-0">
                    <span class="font-semibold text-sm truncate pr-4">
                        Editing: {{ $assignment->script_title }} — #{{ $assignment->order_number }}
                    </span>
                    <div class="flex items-center gap-3 shrink-0">
                        <button type="button"
                            @click="editOpen = false"
                            class="text-sm text-indigo-200 hover:text-white transition-colors">
                            Cancel
                        </button>
                        <button type="button"
                            @click="editOpen = false; document.getElementById('regenerate-form').submit()"
                            class="inline-flex items-center gap-1.5 px-4 py-1.5 text-sm font-semibold bg-green-500 hover:bg-green-400 text-white rounded-md transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                            </svg>
                            Done Editing — Generate New PDF
                        </button>
                    </div>
                </div>

                {{-- Docs iframe --}}
                <iframe
                    src="https://docs.google.com/document/d/{{ $assignment->drive_coverage_doc_id }}/edit"
                    class="flex-1 w-full border-0">
                </iframe>
            </div>
        @endif

    </div>
</x-app-layout>
