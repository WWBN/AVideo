<?php

// Check before a layout resets pagination to render the first page of each row.
function galleryIsDiscoveryHome()
{
    global $global;
    return getSearchVar() === '' && empty($_REQUEST['catName']) && empty($_GET['showOnly'])
        && empty($_GET['tags_id']) && empty($global['isChannel']) && !isInfiniteScroll() && empty($_GET['page']);
}

// Read candidates only for this request. The normal catalog renderer still owns visibility and playback links.
function galleryPersonalRows($settings)
{
    if (!User::isLogged() || !User::getId()) {
        return [];
    }
    $result = sqlDAL::readSql(
        'SELECT videos_id, lastVideoTime FROM videos_statistics WHERE users_id = ? ORDER BY id DESC LIMIT 100',
        'i', [User::getId()]
    );
    if (!$result) {
        return [];
    }
    $positions = [];
    while ($row = sqlDAL::fetchAssoc($result)) {
        $positions[(int) $row['videos_id']] ??= (int) $row['lastVideoTime'];
    }
    sqlDAL::close($result);
    $recent = array_slice(array_keys(array_filter($positions)), 0, 24);
    if (!$recent) {
        return [];
    }

    $request = $_REQUEST;
    $post = $_POST;
    $get = $_GET;
    try {
        unset($_POST['sort'], $_REQUEST['sort'], $_GET['sort']);
        $_REQUEST['current'] = 1;
        $_REQUEST['rowCount'] = count($recent);
        $history = Video::getAllVideos(Video::SORT_TYPE_VIEWABLENOTUNLISTED, false, false, $recent);
        if (!$history) {
            return [];
        }
        $candidates = [];
        if (!empty($settings->ForYou)) {
            $_POST['sort'] = ['v.created' => 'DESC'];
            $_REQUEST['rowCount'] = 36;
            $candidates = Video::getAllVideos(Video::SORT_TYPE_VIEWABLENOTUNLISTED) ?: [];
        }
        return galleryRankRows($history, $positions, $candidates);
    } finally {
        $_REQUEST = $request;
        $_POST = $post;
        $_GET = $get;
    }
}

function galleryRankRows($history, $positions, $candidates)
{
    $rows = ['ContinueWatching' => [], 'ForYou' => []];
    $statuses = Video::getViewableStatus(false);
    $categories = [];
    $channels = [];
    // Catalog sorting may differ from playback order. Resolve the newest visits first.
    $byId = array_column($history, null, 'id');
    foreach ($positions as $id => $seconds) {
        if (!isset($byId[$id])) {
            continue;
        }
        $item = $byId[$id];
        if ($seconds <= 0 || !in_array($item['status'], $statuses, true)) {
            continue;
        }
        // PlayerSkins restarts a video in its final five seconds.
        if ($seconds + 5 < (int) $item['duration_in_seconds']) {
            $rows['ContinueWatching'][] = $item;
        }
        $category = (int) $item['categories_id'];
        $channel = (int) $item['users_id'];
        $categories[$category] = ($categories[$category] ?? 0) + 1;
        $channels[$channel] = ($channels[$channel] ?? 0) + 1;
    }
    $scores = [];
    foreach ($candidates as $item) {
        $id = $item['id'];
        if (isset($positions[$id]) || isset($scores[$id])) {
            continue;
        }
        $score = ($categories[$item['categories_id']] ?? 0) + ($channels[$item['users_id']] ?? 0);
        if ($score) {
            $scores[$id] = $score;
            $rows['ForYou'][] = $item;
        }
    }
    usort($rows['ForYou'], static fn($a, $b) => $scores[$b['id']] <=> $scores[$a['id']]);
    return $rows;
}

function galleryPersonalSection($name, $videos, $settings)
{
    $resume = $name === 'ContinueWatching';
    $label = $settings->{$name . 'CustomTitle'} ?: ($resume ? __('Continue watching') : __('For you'));
    $count = max(1, (int) $settings->{$name . 'RowCount'});
    $videos = array_slice($videos, 0, max(12, $count));
    ?>
    <section class="clear clearfix galeryRowElement" data-gallery-row="<?php echo $name; ?>">
        <h3 class="galleryTitle">
            <i class="fas <?php echo $resume ? 'fa-history' : 'fa-wand-magic-sparkles'; ?>" aria-hidden="true"></i>
            <span><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></span>
        </h3>
        <div class="galleryPersonal" data-limit="<?php echo $count; ?>">
            <?php createGallerySection($videos, true, true); ?>
        </div>
    </section>
    <?php
}
