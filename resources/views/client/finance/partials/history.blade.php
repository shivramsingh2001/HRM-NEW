{{-- $events: a finance review's history, newest first --}}
<div class="card stretch stretch-full mt-3"><div class="card-body">
    <h6>History</h6>
    <ul class="fin-events">
        @foreach ($events as $event)
            <li>
                <b>{{ $event->label() }}</b>{{ $event->note ? ' — '.$event->note : '' }}
                <div class="fin-sub">{{ $event->actor->name ?? 'System' }} · {{ $event->created_at?->format('d M Y, h:i A') }}</div>
            </li>
        @endforeach
    </ul>
</div></div>
