{{-- Restore the workspace preference before first paint, independently of Flux. --}}
<script data-navigate-once>
    try {
        document.documentElement.toggleAttribute('data-pm-sunlight', localStorage.getItem('pitmetric.sunlight-contrast') === '1');
    } catch {
        // Storage can be unavailable in private or restricted browsing.
    }
</script>
