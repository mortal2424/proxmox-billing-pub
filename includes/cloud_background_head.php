<?php $cloudBackgroundIndex=intdiv(time(),3600)%12+1; ?>
<style>:root{--cloud-background-image:url('/img/server-art/cloud-<?= sprintf('%02d',$cloudBackgroundIndex) ?>.webp')}</style>
<link rel="stylesheet" href="/css/cloud-backgrounds.css?v=2">
<script src="/js/cloud-backgrounds.js?v=2" defer></script>
