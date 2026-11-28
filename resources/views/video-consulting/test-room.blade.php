<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Test Your Camera &amp; Mic</h2>
            <a href="{{ route('profile.edit') }}" class="text-sm text-gray-500 hover:text-gray-700">
                &larr; Back to Profile
            </a>
        </div>
    </x-slot>

    @php
        // Solo room — no one else can join, so the chat/people panels have nothing to show.
        // leaveButton stays on so the user can end the test themselves whenever they're done.
        $embedRoomUrl = $roomUrl . (str_contains($roomUrl, '?') ? '&' : '?') . 'chat=off&people=off&logo=off&leaveButton=on';
    @endphp

    <script type="module" src="https://cdn.srv.whereby.com/embed/v3-embed.js"></script>

    <style>
        .test-room-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 1.5rem; max-width: 1000px; margin: 1.5rem auto; }
        .test-room-video { height: calc(100vh - 230px); min-height: 420px; border-radius: 8px; overflow: hidden; background: #111827; }
        .test-room-embed { display: block; width: 100%; height: 100%; border: 0; }
        .test-room-hint { margin-top: 0.75rem; font-size: 0.8rem; color: #6b7280; }
    </style>

    <div class="test-room-card">
        <div class="test-room-video">
            <whereby-embed room="{{ $embedRoomUrl }}" class="test-room-embed"></whereby-embed>
        </div>
        <p class="test-room-hint">This is your own private room — no one else can join. Close this tab or head back to your profile when you're done.</p>
    </div>
</x-app-layout>
