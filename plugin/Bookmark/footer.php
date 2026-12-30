<?php
$chapters = self::getPlayerChapters($rows);
if (class_exists('PlayerSkins')) {
    PlayerSkins::createMarker($rows);
    PlayerSkins::getStartPlayerJS('setTimeout(function(){adjustMarkerWidths();},1000);');
}
if (!empty($chapters)) {
?>
<script>
    window.avideoChapters = <?php echo json_encode($chapters, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?>;
</script>
<?php } ?>
<link  href="<?php echo getURL('plugin/Bookmark/style.css'); ?>" rel="stylesheet" type="text/css"/>
<script src="<?php echo getURL('plugin/Bookmark/script.js'); ?>" type="text/javascript"></script>
