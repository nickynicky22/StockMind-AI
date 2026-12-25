<?php
// Applique le thème avant le chargement du CSS pour éviter tout flash.
// Thème clair par défaut ; le choix explicite de l'utilisateur est conservé.
// Déclare aussi les icônes de marque (Apple, favicon PNG de repli) sur toutes les pages.
?>
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
<link rel="icon" type="image/png" sizes="32x32" href="/assets/img/brand/favicon-32.png">
<meta name="theme-color" content="#4F46E5">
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
