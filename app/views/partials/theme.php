<?php
// Theme toggle script – applied on every page before CSS loads to avoid flash of unstyled content.
?>
<script>
    // Apply stored theme (dark/light) before loading styles.
    try {
        var smTheme = localStorage.getItem('theme');
        if (smTheme !== 'dark' && smTheme !== 'light') {
            smTheme = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
        }
        document.documentElement.dataset.theme = smTheme;
        document.documentElement.style.colorScheme = smTheme;
    } catch (e) {}
</script>
