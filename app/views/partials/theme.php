<?php
// Applique le thème avant le chargement du CSS pour éviter tout flash.
// Thème clair par défaut ; le choix explicite de l'utilisateur est conservé.
?>
<script>
    try {
        var smTheme = localStorage.getItem('theme');
        if (smTheme !== 'dark' && smTheme !== 'light') {
            smTheme = 'light';
        }
        document.documentElement.dataset.theme = smTheme;
        document.documentElement.style.colorScheme = smTheme;
    } catch (e) {}
</script>
