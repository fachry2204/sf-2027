<script>
    // Delegated, so cards swapped in by the live search work too.
    document.addEventListener('click', e => {
        const open = e.target.closest('[data-open]');
        if (open) document.getElementById(open.dataset.open).showModal();
        // A click on the backdrop targets the dialog itself.
        else if (e.target.matches('.rel-modal')) e.target.close();
    });
</script>
