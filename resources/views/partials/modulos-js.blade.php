@once @push('scripts')<script>
document.addEventListener('click', function (e) {
    const b = e.target.closest('[data-todos]'); if (!b) return;
    const caja = b.closest('[data-modulos]'); if (!caja) return;
    caja.querySelectorAll('input[type=checkbox]').forEach(function (c) { c.checked = b.dataset.todos === '1'; });
});
</script>@endpush @endonce
