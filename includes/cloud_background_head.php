<?php $cloudBackgroundIndex=intdiv(time(),3600)%12+1; ?>
<style>:root{--cloud-background-image:url('/img/cloud-backgrounds/cloud-<?= sprintf('%02d',$cloudBackgroundIndex) ?>.webp')}</style>
<link rel="stylesheet" href="/css/cloud-backgrounds.css?v=1">
<script src="/js/cloud-backgrounds.js?v=1" defer></script>
