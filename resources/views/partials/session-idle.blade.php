@auth
<script>
    window.__SESSION_IDLE__ = {
        lifetimeMinutes: {{ (int) config('session.lifetime', 30) }},
        expireUrl: @json(route('session.expired'))
    };
</script>
<script src="{{ asset('js/session-idle.js') }}" defer></script>
@endauth
