<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Test Your Camera &amp; Mic</h2>
            <a href="{{ route('profile.edit') }}" class="text-sm text-gray-500 hover:text-gray-700">
                &larr; Back to Profile
            </a>
        </div>
    </x-slot>

    {{-- Same two-pane shell/class names as video-consulting.call so this page matches the real
         call page's look. No timer/extend/notes/"with" line here — those are all tied to a
         real booked Assignment (scheduled start/end, a counterpart), which a solo test room
         doesn't have. --}}
    <style>
        .call-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 1.5rem; max-width: 1200px; margin: 1.5rem auto; display: flex; gap: 1.5rem; align-items: flex-start; text-align: left; }
        .call-video-pane { flex: 1 1 65%; min-width: 0; height: calc(100vh - 230px); min-height: 420px; border-radius: 8px; overflow: hidden; background: #111827; display: flex; }
        .call-info-pane { flex: 0 0 340px; max-width: 340px; display: flex; flex-direction: column; gap: 0.6rem; }

        .call-title { font-size: 1.1rem; font-weight: 700; color: #1f2937; margin-bottom: 0.1rem; }
        .call-meta { font-size: 0.85rem; color: #4b5563; margin-bottom: 0.1rem; }
        .call-consent { margin-top: 0.5rem; font-size: 0.75rem; color: #9ca3af; }

        .call-embed { display: block; width: 100%; height: 100%; border: 0; }

        @media (max-width: 860px) {
            .call-card { flex-direction: column; }
            .call-video-pane { width: 100%; height: 50vh; min-height: 320px; }
            .call-info-pane { width: 100%; max-width: 100%; }
        }
    </style>

    @php
        // Solo room — no one else can join, so the chat/people panels have nothing to show.
        // leaveButton stays on so the user can end the test themselves whenever they're done.
        $embedRoomUrl = $roomUrl . (str_contains($roomUrl, '?') ? '&' : '?') . 'chat=off&people=off&logo=off&leaveButton=on';
    @endphp

    <script type="module" src="https://cdn.srv.whereby.com/embed/v3-embed.js"></script>

    <div class="call-card">
        <div class="call-video-pane">
            <whereby-embed room="{{ $embedRoomUrl }}" class="call-embed"></whereby-embed>
        </div>

        <div class="call-info-pane">
            <h1 class="call-title">Test Your Camera &amp; Mic</h1>
            <p class="call-meta">This is your own private room — no one else can join.</p>
            <p class="call-consent">Close this tab or head back to your profile when you're done.</p>
        </div>
    </div>
</x-app-layout>
