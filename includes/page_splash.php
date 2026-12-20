<?php
$pageSplashLogo = htmlspecialchars(($pageSplashAssetPrefix ?? '') . 'images/BLifePH_no_bg.png', ENT_QUOTES, 'UTF-8');
?>
<div class="blife-page-splash" id="blifePageSplash" role="status" aria-label="Loading BLife PH">
    <img src="<?= $pageSplashLogo ?>" alt="BLife PH" width="250" height="211">
</div>
<noscript><style>
    body.blife-page-splash-pending { overflow: auto; }
    body.blife-page-splash-pending > :not(#blifePageSplash) { visibility: visible; opacity: 1 !important; }
    #blifePageSplash { display: none; }
</style></noscript>
