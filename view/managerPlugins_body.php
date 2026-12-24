<?php
$uuids = AVideoPlugin::getPluginsOnByDefault();
$wwbnIndexPlugin = AVideoPlugin::isEnabledByName('WWBNIndex');
// Category filter buttons, one per PluginTags constant (Free and Premium first: the most common question).
$pluginTagsList = array_values((new ReflectionClass('PluginTags'))->getStaticProperties());
usort($pluginTagsList, function ($a, $b) {
    $first = ['FREE' => 0, 'PREMIUM' => 1];
    $orderA = isset($first[$a[3]]) ? $first[$a[3]] : 2;
    $orderB = isset($first[$b[3]]) ? $first[$b[3]] : 2;
    return $orderA - $orderB;
});
?>
<div class="container-fluid">
    <div class="panel panel-default">
        <div class="panel-heading tabbable-line">
            <ul class="nav nav-tabs">
                <li class="active"><a data-toggle="tab" href="#menu0"><i class="fa fa-plug"></i> <?php echo __('Installed Plugins'); ?></a></li>
                <li><a data-toggle="tab" href="#menu1"><i class="fa fa-cart-plus"></i> <?php echo __('Plugins Store'); ?></a></li>
            </ul>
        </div>
        <div class="panel-body">
            <div class="tab-content">
                <div id="menu0" class="tab-pane fade in active">
                    <div class="plugin-manager-intro">
                        <div>
                            <h2 class="h4"><?php echo __('Manage plugins'); ?></h2>
                            <p class="text-muted"><?php echo __('Enable only the features you need. Use the filters to find a plugin or check its status.'); ?></p>
                        </div>
                        <div class="plugin-manager-help">
                            <a class="btn btn-default btn-sm" href="https://github.com/WWBN/AVideo/wiki/How-To-Install-a-new-Plugin" target="_blank" rel="noopener noreferrer"><i class="fas fa-book-open"></i> <?php echo __('Plugin guide'); ?></a>
                            <?php echo getTourHelpButton('view/managerPlugins.help.json', 'btn btn-default btn-sm', true); ?>
                        </div>
                    </div>
                    <div class="plugin-manager-toolbar">
                        <div class="row">
                            <div class="col-sm-6 col-md-5">
                                <div class="input-group">
                                    <span class="input-group-addon"><i class="fas fa-search"></i></span>
                                    <input type="search" class="form-control" id="pluginSearch" autocomplete="off" placeholder="<?php echo __("Search by name, description or category"); ?>" aria-label="<?php echo __("Search plugins"); ?>">
                                </div>
                            </div>
                            <div class="col-sm-6 col-md-7 text-right plugin-manager-actions">
                                <button type="button" class="btn btn-warning hidden" id="updateAllPluginsBtn">
                                    <i class="fa fa-wrench"></i> <?php echo __("Update All Plugins"); ?> <span class="badge" id="pluginUpdateCount">0</span>
                                </button>
                                <div class="btn-group">
                                    <button type="button" class="btn btn-default" id="upload">
                                        <i class="fas fa-upload"></i> <?php echo __("Upload a Plugin"); ?>
                                    </button>
                                    <button type="button" class="btn btn-default" id="createPlugin" onclick="avideoModalIframeFull(webSiteRootURL + 'CreatePlugin/');">
                                        <i class="fas fa-plus-circle"></i> <?php echo __("Create a Plugin"); ?>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="plugin-manager-status" role="group" id="pluginStatusFilter" aria-label="<?php echo __("Status"); ?>">
                            <button type="button" class="btn btn-primary btn-sm active" data-status="all" aria-pressed="true">
                                <?php echo __("All"); ?> <span class="badge" data-status-count="all">0</span>
                            </button>
                            <button type="button" class="btn btn-default btn-sm" data-status="enabled" aria-pressed="false">
                                <i class="fas fa-toggle-on text-success"></i> <?php echo __("Enabled"); ?> <span class="badge" data-status-count="enabled">0</span>
                            </button>
                            <button type="button" class="btn btn-default btn-sm" data-status="disabled" aria-pressed="false">
                                <i class="fas fa-toggle-off"></i> <?php echo __("Disabled"); ?> <span class="badge" data-status-count="disabled">0</span>
                            </button>
                            <button type="button" class="btn btn-default btn-sm" data-status="deprecated" aria-pressed="false">
                                <i class="fas fa-exclamation-triangle text-danger"></i> <?php echo __('Deprecated'); ?> <span class="badge" data-status-count="deprecated">0</span>
                            </button>
                            <button type="button" class="btn btn-default btn-sm" data-status="attention" aria-pressed="false" title="<?php echo __("A pending update, missing database tables or a required plugin that is not enabled"); ?>">
                                <i class="fas fa-exclamation-triangle text-warning"></i> <?php echo __("Needs attention"); ?> <span class="badge" data-status-count="attention">0</span>
                            </button>
                        </div>
                        <div class="plugin-manager-filter-tools">
                            <button type="button" class="btn btn-default btn-sm" data-toggle="collapse" data-target="#pluginCategoryFilters" aria-expanded="false" aria-controls="pluginCategoryFilters"><i class="fas fa-tags"></i> <?php echo __('Categories'); ?> <i class="fas fa-angle-down"></i></button>
                            <label class="plugin-manager-group-by" for="pluginGroupBy"><i class="fas fa-layer-group" aria-hidden="true"></i> <?php echo __('Group by'); ?>
                                <select class="form-control input-sm" id="pluginGroupBy">
                                    <option value="status"><?php echo __('Status'); ?></option>
                                    <option value="category"><?php echo __('Category'); ?></option>
                                    <option value="type"><?php echo __('Free'); ?> / <?php echo __('Premium'); ?></option>
                                    <option value="none"><?php echo __('No groups'); ?></option>
                                </select>
                            </label>
                            <button type="button" class="btn btn-link btn-sm hidden" id="pluginFiltersClear"><i class="fas fa-times"></i> <?php echo __('Clear filters'); ?></button>
                            <span class="plugin-manager-summary text-muted" id="PluginTagsTotal" aria-live="polite"></span>
                        </div>
                        <div class="collapse" id="pluginCategoryFilters">
                        <div class="plugin-manager-tags" id="pluginTagFilter" role="group" aria-label="<?php echo __('Categories'); ?>">
                            <?php
                            foreach ($pluginTagsList as $value) {
                            ?>
                                <button type="button" class="btn btn-default btn-xs plugin-tag-filter" data-tag="<?php echo htmlspecialchars($value[3], ENT_QUOTES, 'UTF-8'); ?>" aria-pressed="false">
                                    <?php echo $value[2]; ?> <?php echo __($value[1]); ?> <span class="plugin-tag-count">0</span>
                                </button>
                            <?php
                            }
                            ?>
                        </div>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table id="grid" class="table table-hover">
                            <thead>
                                <tr>
                                    <th class="plugin-col-switch text-center"><?php echo __("Status"); ?></th>
                                    <th class="plugin-col-name"><?php echo __("Plugin"); ?></th>
                                    <th class="plugin-col-modified hidden-sm hidden-xs"><?php echo __("Modified"); ?></th>
                                    <th class="plugin-col-actions"><?php echo __('Actions'); ?></th>
                                    <th></th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                    <div class="text-center text-muted plugin-manager-empty hidden" id="pluginEmptyState">
                        <i class="fas fa-search fa-2x"></i>
                        <p><?php echo __("No plugins match your filters."); ?></p>
                        <button type="button" class="btn btn-default btn-sm" id="pluginEmptyStateClear"><i class="fas fa-times"></i> <?php echo __("Clear filters"); ?></button>
                    </div>
                            <div id="pluginsFormModal" class="modal fade modal-scrollable-body" tabindex="-1" role="dialog" aria-labelledby="pluginsFormModalTitle">
                                <div class="modal-dialog modal-lg" role="document">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <button type="button" class="close" data-dismiss="modal" aria-label="<?php echo __("Close"); ?>"><span aria-hidden="true">&times;</span></button>
                                            <h4 class="modal-title plugin-params-title" id="pluginsFormModalTitle">
                                                <i class="fas fa-plug"></i> <span id="pluginsFormModalName"><?php echo __("Plugin Form"); ?></span>
                                                <small><?php echo __("Parameters"); ?></small>
                                            </h4>
                                            <div class="plugin-params-meta" id="pluginsFormModalMeta"></div>
                                        </div>
                                        <div class="modal-toolbar">
                                            <div id="pluginParamsVisualTools">
                                                <div class="input-group plugin-params-search">
                                                    <span class="input-group-addon"><i class="fas fa-search"></i></span>
                                                    <input type="search" class="form-control" id="pluginParamsSearch" autocomplete="off" placeholder="<?php echo __("Search"); ?>" aria-label="<?php echo __("Search"); ?>">
                                                </div>
                                                <div class="plugin-params-filters">
                                                    <button type="button" class="btn btn-default btn-sm plugin-param-filter hidden" id="is_advanced" data-category="advanced" aria-pressed="false" title="<?php echo __("Advanced: change only if you know what it does"); ?>">
                                                        <i class="plugin-param-filter-state far fa-square"></i> <?php echo __("Show Advanced Options"); ?> <span class="badge">0</span>
                                                    </button>
                                                    <button type="button" class="btn btn-default btn-sm plugin-param-filter hidden" id="is_experimental" data-category="experimental" aria-pressed="false" title="<?php echo __("Experimental: may change or not work as expected"); ?>">
                                                        <i class="plugin-param-filter-state far fa-square"></i> <?php echo __("Show Experimental Options"); ?> <span class="badge">0</span>
                                                    </button>
                                                    <button type="button" class="btn btn-default btn-sm plugin-param-filter hidden" id="is_deprecated" data-category="deprecated" aria-pressed="false" title="<?php echo __("Deprecated: no longer recommended and may be removed"); ?>">
                                                        <i class="plugin-param-filter-state far fa-square"></i> <?php echo __("Show Deprecated Options"); ?> <span class="badge">0</span>
                                                    </button>
                                                    <small class="text-muted plugin-params-count" id="pluginParamsCount"></small>
                                                </div>
                                            </div>
                                            <ul class="nav nav-tabs">
                                                <li class="active"><a data-toggle="tab" href="#visual" id="pluginParamsVisualTab"><i class="fas fa-list"></i> <?php echo __("Visual"); ?></a></li>
                                                <li><a data-toggle="tab" href="#code" id="pluginParamsCodeTab"><i class="fas fa-code"></i> <?php echo __("Code"); ?></a></li>
                                            </ul>
                                        </div>
                                        <div class="modal-body">
                                            <div class="tab-content">
                                                <div id="visual" class="tab-pane fade in active">
                                                    <div id="jsonElements"></div>
                                                </div>
                                                <div id="code" class="tab-pane fade">
                                                    <form class="form-compact" id="updatePluginForm" onsubmit="return false;">
                                                        <input type="hidden" id="inputPluginId">
                                                        <label for="inputData" class="sr-only"><?php echo __('Object Data'); ?></label>
                                                        <textarea class="form-control plugin-params-code" id="inputData" rows="20" spellcheck="false" placeholder="<?php echo __('Object Data'); ?>"></textarea>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <small class="plugin-params-footer-status" id="pluginParamsStatus" aria-live="polite"></small>
                                            <button type="button" class="btn btn-default" data-dismiss="modal"><?php echo __("Close"); ?></button>
                                            <button type="button" class="btn btn-primary" id="savePluginBtn" title="Ctrl+S"><i class="fas fa-save"></i> <?php echo __("Save changes"); ?></button>
                                        </div>
                                    </div><!-- /.modal-content -->
                                </div><!-- /.modal-dialog -->
                            </div>
                </div>
                <div id="menu1" class="tab-pane fade">
                    <div class="panel panel-default">
                        <div class="panel-heading clearfix">
                            <div class="btn-group pull-right" role="group" aria-label="Plugin Store Actions">
                                <a href="https://tutorials.avideo.com/signUp" class="btn btn-success btn-sm" target="_top">
                                    <i class="fa fa-user-plus"></i> Register
                                </a>
                                <a href="https://streamphp.com/marketplace/" class="btn btn-info btn-sm" target="_top">
                                    <i class="fa fa-sign-in"></i> Log In
                                </a>
                                <a href="https://streamphp.com/marketplace/?tab=plugin" class="btn btn-primary btn-sm" target="_top">
                                    <i class="fa fa-plug"></i> Visit Plugin Store
                                </a>
                            </div>
                            <p>Access our Plugin Store to explore, purchase, or upgrade plugins for your AVideo platform.</p>
                            <p>
                                <strong>Need an account?</strong><br>
                                Register a new account or log in to your existing one
                            </p>

                        </div>
                        <div class="panel-body">

                            <ul class="list-group" id="pluginStoreList">
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
            <div class="hidden col-md-3" id="pluginStoreListModel">
                <div class="panel panel-warning">
                    <div class="panel-heading">
                        <h3 class="panel-title"></h3>
                    </div>
                    <div class="panel-body" style="padding: 0;">
                        <div class="the-price">
                            <h1>
                                USD $<span class="int">0</span>.<small class="cents">00</small>
                            </h1>
                        </div>
                        <table class="table" style="margin: 0;">
                            <tr>
                                <td class="center" style="text-align: center; vertical-align: middle; height: 70px;">
                                    <img src="" class="img img-responsive img-rounded img-thumbnail zoom" style="height: 70px;">
                                </td>
                            </tr>
                            <tr class="active">
                                <td class="desc" style="height: 50px;"></td>
                            </tr>
                        </table>
                    </div>
                    <div class="panel-footer">
                        <a href="https://streamphp.com/marketplace/?tab=plugin" class="btn btn-success btn-xs" role="button"><i class="fa fa-cart-plus"></i> <?php echo __("Buy This Plugin"); ?> </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div><!--/.container-->

<div id="pluginsPermissionModal" class="modal fade" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div id="pluginsPermissionModalContent">

        </div>
    </div>
</div>
<script src="<?php echo getURL('view/js/form2JSON.js'); ?>" type="text/javascript"></script>
<script>
    var globalToken = '<?php echo getToken(300); ?>';

    // Texts of the plugin list (filters, row badges and alerts).
    var pluginManagerText = <?php echo json_encode([
        'showing' => __('Showing %s of %s plugins', true),
        'enable' => __('Enable', true),
        'disable' => __('Disable', true),
        'on' => __('On', true),
        'off' => __('Off', true),
        'alwaysEnabled' => __('Always enabled', true),
        'enabled' => __('Enabled', true),
        'disabled' => __('Disabled', true),
        'other' => __('Other', true),
        'free' => __('Free', true),
        'premium' => __('Premium', true),
        'deprecated' => __('Deprecated', true),
        'deprecatedHelp' => __('No longer recommended. Avoid enabling it for new setups.', true),
        'installFirst' => __('Install tables before enabling this plugin.', true),
        'version' => __('Version', true),
        'setupGuide' => __('Setup guide', true),
        'updatePending' => __('Installed version %s, the files are version %s: run the update', true),
        'update' => __('Update', true),
        'runUpdateScript' => __('Run Update Script', true),
        'tablesMissing' => __('The database tables of this plugin are not installed', true),
        'installTables' => __('Install tables', true),
        'storeUpdate' => __('Update Available', true),
        'requires' => __('Requires', true),
        'optional' => __('Optional', true),
        'noDependencies' => __('No dependencies', true),
        'editParameters' => __('Edit parameters', true),
        'permissions' => __('User Groups Permissions', true),
        'moreLess' => __('Show more / less', true),
        'loadError' => __('The plugin list could not be loaded. Please reload the page.', true),
        'switchError' => __('The plugin status could not be changed. Please try again.', true),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    // Translated name of every category, by PluginTags key.
    var pluginTagNames = <?php echo json_encode(array_map(function ($value) {
        return __($value[1], true);
    }, array_column($pluginTagsList, null, 3)), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    // How the list is organized, remembered in this browser: the grouping and the groups the admin closed.
    var pluginGroupModes = ['status', 'category', 'type', 'none'];
    var pluginGrouping = { by: 'status', closed: {} };
    try {
        var savedPluginGrouping = JSON.parse(localStorage.getItem('pluginManagerGrouping')) || {};
        if (pluginGroupModes.indexOf(savedPluginGrouping.by) !== -1) {
            pluginGrouping.by = savedPluginGrouping.by;
        }
        if ($.isPlainObject(savedPluginGrouping.closed)) {
            pluginGrouping.closed = savedPluginGrouping.closed;
        }
    } catch (e) {
        // storage blocked or invalid: keep the default
    }
    // uuid of a plugin just switched on or off: its row moves, so it is brought back into view after the reload
    var pluginSwitchedUuid = '';

    // Current filters of the plugin list: free text, one status and every selected category (all must match).
    var pluginFilters = {
        search: '',
        status: 'all',
        tags: []
    };

    function pluginEscapeHTML(text) {
        return String(text === null || typeof text === 'undefined' ? '' : text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function pluginFormatText(text, values) {
        var i = 0;
        return String(text).replace(/%s/g, function() {
            return pluginEscapeHTML(values[i++]);
        });
    }

    // Link to the plugin's own wiki page (Plugin::$wikiGuides); empty for plugins without a public guide.
    function pluginGuideLink(row) {
        if (!row.wikiURL) {
            return '';
        }
        return ' <a class="btn btn-default btn-xs plugin-guide-link" href="' + pluginEscapeHTML(row.wikiURL) + '" target="_blank" rel="noopener noreferrer" aria-label="' + pluginEscapeHTML(pluginManagerText.setupGuide + ': ' + row.name) + '"><i class="fas fa-book-open" aria-hidden="true"></i> ' + pluginEscapeHTML(pluginManagerText.setupGuide) + '</a>';
    }

    // Many descriptions end with their own wiki "Help" link: drop it when the guide link is already shown.
    function pluginDescriptionHTML(row) {
        var description = String(row.description || '');
        if (!row.wikiURL) {
            return description;
        }
        var link = '<a\\s[^>]*github\\.com/WWBN/AVideo/wiki/[^>]*>\\s*(?:<i\\s[^>]*></i>)?\\s*Help\\s*</a>';
        return description.replace(new RegExp('(?:<br\\s*/?>\\s*)?(?:<small>\\s*' + link + '\\s*</small>|' + link + ')', 'gi'), '');
    }

    // Status, version and Free/Premium of a plugin, under the title of its parameters modal.
    function pluginParamsModalMeta(row) {
        var html = row.enabled ?
            '<span class="label label-success"><i class="fas fa-toggle-on" aria-hidden="true"></i> ' + pluginEscapeHTML(pluginManagerText.on) + '</span>' :
            '<span class="label label-default"><i class="fas fa-toggle-off" aria-hidden="true"></i> ' + pluginEscapeHTML(pluginManagerText.off) + '</span>';
        if (row.isCorePlugin) {
            html += ' <span class="label label-success"><i class="fas fa-check" aria-hidden="true"></i> ' + pluginEscapeHTML(pluginManagerText.free) + '</span>';
        } else if (typeof row.isCorePlugin !== 'undefined') {
            html += ' <span class="label label-warning"><i class="fas fa-crown" aria-hidden="true"></i> ' + pluginEscapeHTML(pluginManagerText.premium) + '</span>';
        }
        if (row.isDeprecated) {
            html += ' <span class="label label-danger"><i class="fas fa-times-circle" aria-hidden="true"></i> ' + pluginEscapeHTML(pluginManagerText.deprecated) + '</span>';
        }
        if (row.pluginversion) {
            html += ' <small class="text-muted" title="' + pluginEscapeHTML(pluginManagerText.version) + '">v' + pluginEscapeHTML(row.pluginversion) + '</small>';
        }
        if (row.dir && row.dir !== row.name) {
            html += ' <small class="text-muted">plugin/' + pluginEscapeHTML(row.dir) + '</small>';
        }
        html += pluginGuideLink(row);
        return html;
    }

    // [bootstrap class, label, icon HTML, key] of every PluginTags entry of the row.
    function pluginRowTags(row) {
        return (row.tags || []).filter(function(tag) {
            return tag && typeof tag === 'object' && tag.length >= 4;
        });
    }

    function pluginRowHasTag(row, key) {
        return pluginRowTags(row).some(function(tag) {
            return tag[3] === key;
        });
    }

    function pluginRowNeedsUpdate(row) {
        return !!(row.installedPlugin && row.installedPlugin.pluginversion && row.installedPlugin.pluginversion != row.pluginversion);
    }

    function pluginRowMissingRequired(row) {
        return (row.dependencies || []).filter(function(d) {
            return d.required && !d.enabled;
        });
    }

    function pluginRowNeedsAttention(row) {
        return pluginRowNeedsUpdate(row) || !row.isPluginTablesInstalled || (row.enabled && pluginRowMissingRequired(row).length > 0);
    }

    // Lowercase text the search box looks into; the description is plugin HTML, read as text by an inert parser.
    function pluginRowSearchText(row) {
        if (typeof row._pluginSearchText === 'string') {
            return row._pluginSearchText;
        }
        var description = '';
        try {
            description = new DOMParser().parseFromString(String(row.description || ''), 'text/html').body.textContent;
        } catch (e) {
            description = String(row.description || '');
        }
        var tags = pluginRowTags(row).map(function(tag) {
            return tag[1];
        });
        (row.tags || []).forEach(function(tag) {
            if (typeof tag === 'string') {
                tags.push(tag);
            }
        });
        row._pluginSearchText = [row.name, row.dir, description, tags.join(' ')].join(' ').toLowerCase();
        return row._pluginSearchText;
    }

    function pluginRowMatchesStatus(row, status) {
        switch (status) {
            case 'enabled':
                return !!row.enabled;
            case 'disabled':
                return !row.enabled;
            case 'attention':
                return pluginRowNeedsAttention(row);
            case 'deprecated':
                return !!row.isDeprecated;
        }
        return true;
    }

    function pluginRowMatchesFilters(row) {
        if (!pluginRowMatchesStatus(row, pluginFilters.status)) {
            return false;
        }
        for (var i = 0; i < pluginFilters.tags.length; i++) {
            if (!pluginRowHasTag(row, pluginFilters.tags[i])) {
                return false;
            }
        }
        if (pluginFilters.search) {
            var text = pluginRowSearchText(row);
            var words = pluginFilters.search.split(/\s+/);
            for (var j = 0; j < words.length; j++) {
                if (words[j] && text.indexOf(words[j]) === -1) {
                    return false;
                }
            }
        }
        return true;
    }

    // Group of a row: its key and title. Deprecated plugins have their own group in every mode, even while enabled.
    function pluginRowGroup(row, by) {
        if (row.isDeprecated) {
            return { key: 'deprecated', title: pluginManagerText.deprecated };
        }
        if (by === 'status') {
            return row.enabled ? { key: 'enabled', title: pluginManagerText.enabled } : { key: 'disabled', title: pluginManagerText.disabled };
        }
        if (by === 'type') {
            return row.isCorePlugin ? { key: 'free', title: pluginManagerText.free } : { key: 'premium', title: pluginManagerText.premium };
        }
        if (by === 'category') {
            // a plugin may have several categories: the first subject it declares is the main one
            var main = pluginRowTags(row).filter(function(tag) {
                return ['FREE', 'PREMIUM', 'DEPRECATED', 'RECOMMENDED', 'UNDERDEVELOPMENT'].indexOf(tag[3]) === -1;
            })[0];
            return main ? { key: 'tag' + main[3], title: pluginTagNames[main[3]] || main[1] } : { key: 'other', title: pluginManagerText.other };
        }
        return { key: 'all', title: '' };
    }

    // Position of every row before the column chosen by the admin: groups in order (deprecated last) and, inside a
    // group, enabled plugins first. Without groups only the deprecated ones are moved, to the end.
    function pluginGroupPositions(rows, by) {
        var titles = {};
        rows.forEach(function(row) {
            var group = pluginRowGroup(row, by);
            titles[group.key] = group.title;
        });
        var last = ['other', 'deprecated'];
        var fixed = ['enabled', 'disabled', 'free', 'premium', 'all'];
        var keys = Object.keys(titles).sort(function(a, b) {
            return (last.indexOf(a) - last.indexOf(b)) || (fixed.indexOf(a) - fixed.indexOf(b)) || titles[a].localeCompare(titles[b]);
        });
        return rows.map(function(row) {
            return keys.indexOf(pluginRowGroup(row, by).key) * 2 + (by === 'none' || row.enabled ? 0 : 1);
        });
    }

    function savePluginGrouping() {
        try {
            localStorage.setItem('pluginManagerGrouping', JSON.stringify(pluginGrouping));
        } catch (e) {
            // storage blocked: the choice lasts until the page is reloaded
        }
    }

    // Title row above each group. Closed groups are ignored while filtering, so no match stays hidden.
    function updatePluginGroupHeaders(filtering) {
        $('#grid tbody tr.plugin-group-row').remove();
        if (pluginGrouping.by === 'none') {
            return;
        }
        var table = $('#grid').DataTable();
        var columns = $('#grid thead th:visible').length || 4;
        var groups = {};
        table.rows({ order: 'applied' }).every(function() {
            var $row = $(this.node());
            if ($row.hasClass('hidden')) {
                return;
            }
            var group = pluginRowGroup(this.data(), pluginGrouping.by);
            var id = pluginGrouping.by + ':' + group.key;
            var closed = !filtering && !!pluginGrouping.closed[id];
            if (!groups[id]) {
                groups[id] = { count: 0, header: $('<tr class="plugin-group-row"><td><button type="button" class="btn btn-link plugin-group-toggle"><i class="fas" aria-hidden="true"></i> <span class="plugin-group-title"></span> <span class="badge"></span></button></td></tr>') };
                groups[id].header.addClass('plugin-group-' + group.key).children('td').attr('colspan', columns);
                groups[id].header.find('.plugin-group-title').text(group.title);
                groups[id].header.find('button').attr({ 'data-group': id, 'aria-expanded': closed ? 'false' : 'true' }).prop('disabled', filtering);
                groups[id].header.find('i').addClass(closed ? 'fa-chevron-right' : 'fa-chevron-down');
                $row.before(groups[id].header);
            }
            groups[id].count++;
            $row.toggleClass('hidden', closed);
        });
        Object.keys(groups).forEach(function(id) {
            groups[id].header.find('.badge').text(groups[id].count);
        });
    }

    // tbody-only data rows: excludes the thead row, the group titles and any DataTables "no data available" placeholder row
    function getGridDataRows() {
        return $('#grid tbody tr').not('.plugin-group-row').not(':has(td.dataTables_empty)');
    }

    function getPluginGridRows() {
        if (!$.fn.DataTable || !$.fn.DataTable.isDataTable('#grid')) {
            return [];
        }
        return $('#grid').DataTable().rows().data().toArray();
    }

    // Counts on the status and category buttons, always over every plugin.
    function updatePluginFilterCounts() {
        var rows = getPluginGridRows();
        var counts = { all: rows.length, enabled: 0, disabled: 0, deprecated: 0, attention: 0 };
        var tagCounts = {};
        rows.forEach(function(row) {
            counts[row.enabled ? 'enabled' : 'disabled']++;
            if (row.isDeprecated) {
                counts.deprecated++;
            }
            if (pluginRowNeedsAttention(row)) {
                counts.attention++;
            }
            pluginRowTags(row).forEach(function(tag) {
                tagCounts[tag[3]] = (tagCounts[tag[3]] || 0) + 1;
            });
        });
        Object.keys(counts).forEach(function(key) {
            $('[data-status-count="' + key + '"]').text(counts[key]);
        });
        $('[data-status="attention"]').toggleClass('hidden', counts.attention === 0 && pluginFilters.status !== 'attention');
        $('.plugin-tag-filter').each(function() {
            var key = $(this).attr('data-tag');
            var total = tagCounts[key] || 0;
            $(this).find('.plugin-tag-count').text(total);
            $(this).toggleClass('hidden', total === 0 && pluginFilters.tags.indexOf(key) === -1);
        });
        var needUpdate = rows.filter(pluginRowNeedsUpdate).length;
        $('#pluginUpdateCount').text(needUpdate);
        $('#updateAllPluginsBtn').toggleClass('hidden', needUpdate === 0);
    }

    function applyPluginFilters() {
        if (!$.fn.DataTable || !$.fn.DataTable.isDataTable('#grid')) {
            return;
        }
        var total = 0;
        var visible = 0;
        $('#grid').DataTable().rows().every(function() {
            var row = this.data();
            var node = this.node();
            if (!row || !node) {
                return;
            }
            total++;
            var show = pluginRowMatchesFilters(row);
            if (show) {
                visible++;
            }
            $(node).toggleClass('hidden', !show);
        });
        var filtering = pluginFilters.search !== '' || pluginFilters.status !== 'all' || pluginFilters.tags.length > 0;
        $('#pluginFiltersClear').toggleClass('hidden', !filtering);
        $('#pluginEmptyState').toggleClass('hidden', !(total > 0 && visible === 0));
        $('#PluginTagsTotal').text(total ? pluginFormatText(pluginManagerText.showing, [visible, total]) : '');
        updatePluginGroupHeaders(filtering);
        updatePluginDescriptionToggles();
    }

    // Kept for code that still calls the old filter functions.
    function processShow() {
        applyPluginFilters();
    }

    function totalVisible() {
        applyPluginFilters();
    }

    function setPluginStatusFilter(status) {
        pluginFilters.status = status;
        $('#pluginStatusFilter [data-status]').each(function() {
            var active = $(this).attr('data-status') === status;
            $(this).toggleClass('btn-primary active', active).toggleClass('btn-default', !active).attr('aria-pressed', active ? 'true' : 'false');
        });
        applyPluginFilters();
    }

    function togglePluginTagFilter(key) {
        var index = pluginFilters.tags.indexOf(key);
        if (index === -1) {
            pluginFilters.tags.push(key);
        } else {
            pluginFilters.tags.splice(index, 1);
        }
        $('.plugin-tag-filter').each(function() {
            var active = pluginFilters.tags.indexOf($(this).attr('data-tag')) !== -1;
            $(this).toggleClass('btn-primary active', active).toggleClass('btn-default', !active).attr('aria-pressed', active ? 'true' : 'false');
        });
        applyPluginFilters();
    }

    function clearPluginFilters() {
        pluginFilters.search = '';
        pluginFilters.tags = [];
        $('#pluginSearch').val('');
        $('.plugin-tag-filter').removeClass('btn-primary active').addClass('btn-default').attr('aria-pressed', 'false');
        setPluginStatusFilter('all');
        updatePluginFilterCounts();
    }

    // The expand button is shown only when the collapsed description is really cut.
    function updatePluginDescriptionToggles() {
        $('#grid tbody tr:not(.hidden) .plugin-item-description').each(function() {
            if (!$(this).hasClass('pluginDescription')) {
                return;
            }
            var cut = this.scrollHeight - this.clientHeight > 2;
            $(this).children('.plugin-desc-toggle').toggleClass('hidden', !cut);
        });
    }

    // Plugin descriptions (e.g. Scheduler) call this with an element whose parent is the description box.
    function tooglePluginDescription(t) {
        if ($(t).parent().hasClass('pluginDescription')) {
            $(t).parent().removeClass('pluginDescription');
            $(t).find('i').removeClass('fa-plus');
            $(t).find('i').addClass('fa-minus');
        } else {
            $(t).parent().addClass('pluginDescription');
            $(t).find('i').addClass('fa-plus');
            $(t).find('i').removeClass('fa-minus');
        }
    }

    $(function() {
        var searchTimeout = null;
        $('#pluginSearch').on('input', function() {
            var value = $(this).val();
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(function() {
                pluginFilters.search = String(value).trim().toLowerCase();
                applyPluginFilters();
            }, 150);
        }).on('keydown', function(e) {
            if (e.key === 'Escape' && $(this).val() !== '') {
                e.preventDefault();
                $(this).val('').trigger('input');
            }
        });
        $('#pluginStatusFilter').on('click', '[data-status]', function() {
            setPluginStatusFilter($(this).attr('data-status'));
        });
        $('#pluginTagFilter').on('click', '.plugin-tag-filter', function() {
            togglePluginTagFilter($(this).attr('data-tag'));
        });
        $('#pluginFiltersClear, #pluginEmptyStateClear').on('click', clearPluginFilters);
        $('#pluginGroupBy').val(pluginGrouping.by).on('change', function() {
            pluginGrouping.by = $(this).val();
            savePluginGrouping();
            $('#grid').DataTable().draw();
        });
        $('#grid').on('click', '.plugin-group-toggle', function() {
            var id = $(this).attr('data-group');
            if (pluginGrouping.closed[id]) {
                delete pluginGrouping.closed[id];
            } else {
                pluginGrouping.closed[id] = true;
            }
            savePluginGrouping();
            applyPluginFilters();
            // the title rows were rebuilt: keep the keyboard focus on the same one
            $('.plugin-group-toggle').filter(function() {
                return $(this).attr('data-group') === id;
            }).trigger('focus');
        });
        var resizeTimeout = null;
        $(window).on('resize', function() {
            clearTimeout(resizeTimeout);
            resizeTimeout = setTimeout(function() {
                $('#grid .plugin-group-row > td').attr('colspan', $('#grid thead th:visible').length || 4);
                updatePluginDescriptionToggles();
            }, 200);
        });
    });


    // Texts of the plugin parameters form (view/js/form2JSON.js reads them when it renders).
    var pluginParametersFormText = <?php echo json_encode([
        'advanced' => __('Advanced', true),
        'experimental' => __('Experimental', true),
        'deprecated' => __('Deprecated', true),
        'advancedHelp' => __('Advanced: change only if you know what it does', true),
        'experimentalHelp' => __('Experimental: may change or not work as expected', true),
        'deprecatedHelp' => __('Deprecated: no longer recommended and may be removed', true),
        'changed' => __('Changed', true),
        'changedSettings' => __('changed setting(s)', true),
        'unsavedChanges' => __('Unsaved changes', true),
        'discardChanges' => __('You have unsaved changes. Close without saving?', true),
        'help' => __('Help', true),
        'showing' => __('Showing', true),
        'noMatch' => __('No settings match your search.', true),
        'currentValue' => __('current value', true),
        'codeOnly' => __('This value can only be edited in the Code tab.', true),
        'showPassword' => __('Show password', true),
        'settingKey' => __('Setting name in the Code tab', true),
        'mustBeNumber' => __('Please enter a number.', true),
        'invalidJSON' => __('The Code tab does not contain valid JSON.', true),
        'saved' => __('Saved', true),
        'saveError' => __('Settings not saved. Please try again.', true),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    // The text to send to objects/pluginAddDataObject.json.php, or false when the form cannot be saved as it is.
    function getPluginParametersPayload() {
        if ($('#code').hasClass('active')) {
            var text = $('#inputData').val();
            if (String(text).trim() === '') {
                // Documented reset (wiki How-to-Reset-an-AVideo-Plugin): an empty Code tab erases the saved
                // settings, so the plugin goes back to its defaults.
                return '';
            }
            var parsed = null;
            try {
                parsed = JSON.parse(text);
            } catch (e) {
                avideoAlertError(pluginParametersFormText.invalidJSON + ' ' + e.message);
                return false;
            }
            if (parsed === null || typeof parsed !== 'object' || Array.isArray(parsed)) {
                avideoAlertError(pluginParametersFormText.invalidJSON);
                return false;
            }
            return text;
        }
        var invalid = pluginParametersFormFirstInvalid();
        if (invalid) {
            avideoToastError(pluginParametersFormText.mustBeNumber);
            return false;
        }
        return JSON.stringify(formToJson());
    }

    function getPluginParametersSaveError(response) {
        if (response && typeof response.error === 'string' && response.error !== '') {
            return response.error;
        }
        if (response && typeof response.msg === 'string' && response.msg !== '') {
            return response.msg;
        }
        return pluginParametersFormText.saveError;
    }

    // The grid reload after a save can take seconds; until it ends, reopening the plugin must show what was just
    // saved, or saving again would send the old values back. The reload then replaces this with the server's data.
    function updatePluginRowDataObject(pluginId, payload) {
        try {
            var saved = JSON.parse(payload);
            $('#grid').DataTable().rows().every(function() {
                var row = this.data();
                if (!row || String(row.id) !== String(pluginId) || !row.data_object) {
                    return;
                }
                var keys = Object.keys(saved);
                Object.keys(row.data_object).forEach(function(key, index) {
                    // display-only avideoPluginHTML_* blocks are not sent; keep them for the form
                    if (!Object.prototype.hasOwnProperty.call(saved, key) && key.indexOf('avideoPluginHTML_') === 0) {
                        keys.splice(Math.min(index, keys.length), 0, key);
                    }
                });
                var merged = {};
                keys.forEach(function(key) {
                    Object.defineProperty(merged, key, {
                        value: Object.prototype.hasOwnProperty.call(saved, key) ? saved[key] : row.data_object[key],
                        enumerable: true,
                        writable: true,
                        configurable: true
                    });
                });
                row.data_object = merged;
            });
        } catch (e) {
            console.log('updatePluginRowDataObject', e);
        }
    }

    var pluginParametersFormAllowClose = false;
    var pluginParametersFormSaving = false;

    function savePluginParameters() {
        if (pluginParametersFormSaving) {
            return;
        }
        var payload = getPluginParametersPayload();
        if (payload === false) {
            return;
        }
        pluginParametersFormSaving = true;
        modal.showPleaseWait();
        $.ajax({
            url: webSiteRootURL + 'objects/pluginAddDataObject.json.php',
            data: {
                "id": $('#inputPluginId').val(),
                "object_data": payload
            },
            type: 'post',
            dataType: 'json',
            success: function(response) {
                // Success is {"status":"<id>"}; a failed save() gives an empty status, refusals give {"error":"..."}.
                if (!response || response.error || response.status === '') {
                    avideoAlertError(getPluginParametersSaveError(response));
                    return;
                }
                updatePluginRowDataObject($('#inputPluginId').val(), payload);
                pluginParametersFormAllowClose = true;
                $('#pluginsFormModal').modal('hide');
                avideoToastSuccess(pluginParametersFormText.saved);
                $("#grid").bootgrid('reload');
            },
            error: function(xhr) {
                avideoAlertError(getPluginParametersSaveError(xhr.responseJSON));
            },
            complete: function() {
                pluginParametersFormSaving = false;
                modal.hidePleaseWait();
            }
        });
    }

    $(function() {
        var $formModal = $('#pluginsFormModal');
        $('#savePluginBtn').on('click', savePluginParameters);
        $formModal.on('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && !e.altKey && String(e.key).toLowerCase() === 's') {
                e.preventDefault();
                savePluginParameters();
            }
        });
        // Leaving the Code tab applies its JSON to the form; invalid JSON keeps the user there.
        $('#pluginParamsVisualTab').on('show.bs.tab', function(e) {
            var error = pluginParametersFormApplyCode();
            if (error) {
                e.preventDefault();
                avideoAlertError(error);
            }
        });
        $('#pluginParamsVisualTab').on('shown.bs.tab', function() {
            $('#pluginParamsVisualTools').removeClass('hidden');
            pluginParametersFormRefreshStatus();
        });
        $('#pluginParamsCodeTab').on('show.bs.tab', function() {
            pluginParametersFormSyncCode();
        });
        $('#pluginParamsCodeTab').on('shown.bs.tab', function() {
            $('#pluginParamsVisualTools').addClass('hidden');
            pluginParametersFormRefreshStatus();
        });
        $formModal.on('hide.bs.modal', function(e) {
            if (e.target !== this || pluginParametersFormAllowClose) {
                return;
            }
            var codeChanged = $('#code').hasClass('active') && $('#inputData').val() !== pluginParametersForm.codeSynced;
            if (!codeChanged && !pluginParametersFormIsDirty()) {
                return;
            }
            e.preventDefault();
            avideoConfirm(pluginParametersFormText.discardChanges).then(function(confirmed) {
                if (confirmed) {
                    pluginParametersFormAllowClose = true;
                    $formModal.modal('hide');
                }
            });
        });
        $formModal.on('hidden.bs.modal', function(e) {
            if (e.target === this) {
                pluginParametersFormAllowClose = false;
            }
        });
    });

    function pluginPermissionsBtn(plugins_id) {
        modal.showPleaseWait();
        $("#pluginsPermissionModalContent").html('');
        $.ajax({
            url: webSiteRootURL + 'plugin/Permissions/getPermissionsFromPlugin.html.php?plugins_id=' + plugins_id,
            success: function(response) {
                modal.hidePleaseWait();
                $("#pluginsPermissionModalContent").html(response);
                $('#pluginsPermissionModal').modal();
            }
        });
    }
    var panelCount = 0;
    $(document).ready(function() {


        var myTextarea = document.getElementById("inputData");
        // $('#grid').bootgrid('reload'|'getCurrentRows') calls below are translated onto this DataTable
        // by the shared bridge in view/js/avideoDataTable.js (loaded via Page::loadBasicCSSAndJS()).

        var pluginsOnByDefault = <?php echo json_encode(array_values($uuids)); ?>;
        var pluginFormatters = {
                "switch": function(row) {
                    var required = pluginsOnByDefault.indexOf(row.uuid) !== -1;
                    if (required) {
                        // plugins the site needs are always enabled: turn one on if it is not yet
                        if (!row.enabled) {
                            $.ajax({
                                url: webSiteRootURL + 'objects/pluginSwitch.json.php',
                                data: {
                                    "uuid": row.uuid,
                                    "name": row.name,
                                    "dir": row.dir,
                                    "enable": true,
                                    "globalToken": globalToken
                                },
                                type: 'post',
                                success: function(response) {}
                            });
                        }
                    }
                    var needsTables = !(row.isPluginTablesInstalled || !row.databaseScript || (row.installedPlugin && row.installedPlugin.hasOwnProperty('pluginversion')));
                    var locked = required || needsTables;
                    var enabled = required || !!row.enabled;
                    var uuid = pluginEscapeHTML(row.uuid);
                    var checked = enabled ? ' checked="checked"' : '';
                    var title = required ? pluginManagerText.alwaysEnabled : (needsTables ? pluginManagerText.installFirst : (enabled ? pluginManagerText.disable : pluginManagerText.enable));
                    return '<div class="material-switch plugin-toggle" title="' + pluginEscapeHTML(title + ': ' + row.name) + '">' +
                        '<input name="enable' + uuid + '" id="enable' + uuid + '" type="checkbox" role="switch" value="0" class="pluginSwitch sr-only" data-pname="' + pluginEscapeHTML(row.name) + '" ' + checked + (locked ? ' disabled="disabled"' : '') + ' aria-label="' + pluginEscapeHTML(title + ': ' + row.name) + '" />' +
                        '<label for="enable' + uuid + '" class="label-success"></label></div>' +
                        '<small class="plugin-switch-state ' + (enabled ? 'text-success' : '') + '">' + (required ? '<i class="fas fa-lock" aria-hidden="true"></i> ' : '') + pluginEscapeHTML(enabled ? pluginManagerText.on : pluginManagerText.off) + '</small>';
                },
                "commands": function(column, row) {
                    var html = '';
                    if (row.id && !$.isEmptyObject(row.data_object)) {
                        html += '<button type="button" class="btn btn-xs btn-default command-edit btn-block" data-row-id="' + pluginEscapeHTML(row.id) + '" data-pname="' + pluginEscapeHTML(row.name) + '"><i class="fas fa-sliders-h"></i> ' + pluginEscapeHTML(pluginManagerText.editParameters) + '</button>';
                    }
                    if (row.hasOwnProperty("permissions") && row.permissions.length) {
                        var disabled = !row.isPluginTablesInstalled ? ' disabled="disabled" ' : '';
                        html += '<button ' + disabled + ' type="button" class="btn btn-xs btn-default btn-block" onclick="pluginPermissionsBtn(' + parseInt(row.id, 10) + ')"><i class="fa fa-users" aria-hidden="true"></i> ' + pluginEscapeHTML(pluginManagerText.permissions) + '</button>';
                    }
                    // the plugin's own menu (getPluginMenu()) only while it is enabled
                    if (row.installedPlugin && row.installedPlugin.status == 'active' && row.pluginMenu) {
                        html += row.pluginMenu;
                    }
                    return html;
                },
                "plugin": function(row) {
                    var uuid = pluginEscapeHTML(row.uuid);
                    var html = '<span class="plugin-anchor" id="plugin' + uuid + '"></span>';
                    html += '<div class="plugin-item-title"><a href="#plugin' + uuid + '" class="plugin-item-name">' + pluginEscapeHTML(row.name) + '</a>';
                    if (row.dir && row.dir !== row.name) {
                        html += ' <small class="text-muted">(' + pluginEscapeHTML(row.dir) + ')</small>';
                    }
                    // Free = distributed with AVideo, Premium = own repository (see Plugin::getDistributionTags())
                    if (row.isCorePlugin) {
                        html += ' <span class="label label-success"><i class="fas fa-check"></i> ' + pluginEscapeHTML(pluginManagerText.free) + '</span>';
                    } else if (typeof row.isCorePlugin !== 'undefined') {
                        html += ' <span class="label label-warning"><i class="fas fa-crown"></i> ' + pluginEscapeHTML(pluginManagerText.premium) + '</span>';
                    }
                    if (row.isDeprecated) {
                        html += ' <span class="label label-danger"><i class="fas fa-times-circle"></i> ' + pluginEscapeHTML(pluginManagerText.deprecated) + '</span>';
                    }
                    if (row.pluginversion) {
                        html += ' <small class="text-muted plugin-item-version" title="' + pluginEscapeHTML(pluginManagerText.version) + '">v' + pluginEscapeHTML(row.pluginversion) + '</small>';
                    }
                    if ((row.tags || []).indexOf('update') !== -1) {
                        html += ' <a class="label label-warning" href="https://streamphp.com/marketplace/" target="_blank" rel="noopener noreferrer"><i class="fas fa-cloud-download-alt"></i> ' + pluginEscapeHTML(pluginManagerText.storeUpdate) + ': v' + pluginEscapeHTML(row.pluginversionMarketPlace) + '</a>';
                    }
                    html += pluginGuideLink(row);
                    html += '</div>';
                    if (row.isDeprecated) {
                        html += '<div class="plugin-item-deprecated"><i class="fas fa-exclamation-triangle text-danger" aria-hidden="true"></i> ' + pluginEscapeHTML(pluginManagerText.deprecatedHelp) + '</div>';
                    }
                    if (pluginRowNeedsUpdate(row)) {
                        html += '<div class="plugin-item-alert text-warning"><small><i class="fas fa-exclamation-triangle"></i> ' + pluginFormatText(pluginManagerText.updatePending, [row.installedPlugin.pluginversion, row.pluginversion]) + '</small>' +
                            '<button type="button" class="btn btn-xs btn-warning command-update" data-row-id="' + pluginEscapeHTML(row.id) + '" title="' + pluginEscapeHTML(pluginManagerText.runUpdateScript) + '"><i class="fa fa-wrench" aria-hidden="true"></i> ' + pluginEscapeHTML(pluginManagerText.update) + ' v' + pluginEscapeHTML(row.pluginversion) + '</button></div>';
                    }
                    if (!row.isPluginTablesInstalled) {
                        html += '<div class="plugin-item-alert text-danger"><small><i class="fas fa-database"></i> ' + pluginEscapeHTML(pluginManagerText.tablesMissing) + '</small>' +
                            '<button type="button" class="btn btn-xs btn-danger command-sql" data-row-id="' + pluginEscapeHTML(row.id) + '"><i class="fa fa-database" aria-hidden="true"></i> ' + pluginEscapeHTML(pluginManagerText.installTables) + '</button></div>';
                    }
                    // the description is HTML written by the plugin (getDescription()), shown as it was before
                    html += '<div class="plugin-item-description pluginDescription"><button type="button" class="btn btn-default btn-xs plugin-desc-toggle hidden" onclick="tooglePluginDescription(this);" title="' + pluginEscapeHTML(pluginManagerText.moreLess) + '"><i class="fas fa-plus"></i></button> ' + pluginDescriptionHTML(row) + '</div>';
                    html += pluginFormatters.tags(row);
                    html += pluginFormatters.dependencyWarning(row);
                    return html;
                },
                "tags": function(row) {
                    // Free, Premium and Deprecated are already next to the name
                    var shownInTitle = ['FREE', 'PREMIUM', 'DEPRECATED'];
                    var tags = '';
                    (row.tags || []).forEach(function(tag) {
                        if (tag && typeof tag === 'object') {
                            if (shownInTitle.indexOf(tag[3]) === -1) {
                                tags += '<span class="label label-' + pluginEscapeHTML(tag[0]) + '">' + tag[2] + ' ' + pluginEscapeHTML(tag[1]) + '</span> ';
                            }
                        } else if (typeof tag === 'string' && tag !== 'update' && tag !== 'free') {
                            var cl = "primary";
                            if (tag === 'firstPage') {
                                cl = 'danger';
                            } else if (tag === 'login') {
                                cl = 'info';
                            }
                            tags += '<span class="label label-' + cl + '">' + pluginEscapeHTML(tag) + '</span> ';
                        }
                    });
                    return tags ? '<div class="plugin-item-tags">' + tags + '</div>' : '';
                },
                "dependencyWarning": function(row) {
                    if (!row.dependencies || !row.dependencies.length) {
                        return '';
                    }
                    // Required dependencies always warn when missing, regardless of this plugin's own
                    // enabled state - "required" means it cannot work correctly without it. Optional
                    // dependencies are shown separately, calmly - e.g. API works fine without every
                    // optional integration, that endpoint just won't respond, nothing to alarm about.
                    var iconSpan = function(iconHtml) { return '<span class="plugin-dependency-icon">' + iconHtml + '</span>'; };
                    var required = row.dependencies.filter(function(d) { return d.required; });
                    var optional = row.dependencies.filter(function(d) { return !d.required; });
                    var html = '';
                    var requiredMissing = pluginRowMissingRequired(row);
                    if (requiredMissing.length) {
                        var missingNames = requiredMissing.map(function(d) { return pluginEscapeHTML(d.pluginName); }).join(', ');
                        html += '<div class="pluginDependencyStatus"><small class="text-danger">' + iconSpan('<i class="fas fa-exclamation-triangle"></i>') + ' ' + pluginEscapeHTML(pluginManagerText.requires) + ': <strong>' + missingNames + '</strong></small></div>';
                    } else if (required.length) {
                        var requiredNames = required.map(function(d) { return pluginEscapeHTML(d.pluginName); }).join(', ');
                        html += '<div class="pluginDependencyStatus text-muted"><small>' + iconSpan('<i class="fas fa-check-circle text-success"></i>') + ' ' + pluginEscapeHTML(pluginManagerText.requires) + ': ' + requiredNames + '</small></div>';
                    }
                    if (optional.length) {
                        var optionalItems = optional.map(function(d) {
                            var icon = d.enabled ? '<i class="fas fa-check-circle text-success"></i>' : '<i class="far fa-circle text-muted"></i>';
                            return icon + ' ' + pluginEscapeHTML(d.pluginName);
                        }).join(', ');
                        html += '<div class="pluginDependencyStatus text-muted"><small>' + iconSpan('<i class="fas fa-info-circle"></i>') + ' ' + pluginEscapeHTML(pluginManagerText.optional) + ': ' + optionalItems + '</small></div>';
                    }
                    return html;
                },
                "modified": function(column, row) {
                    if (!row.modified || row.modified == '' || row.modified == '0000-00-00 00:00:00') {
                        return '<small class="text-muted"><i class="fas fa-minus"></i></small>';
                    }
                    var date = new Date(row.modified);
                    var now = new Date();
                    var diff = Math.floor((now - date) / 1000); // seconds
                    var timeAgo = '';

                    if (diff < 60) {
                        timeAgo = '<?php echo __("just now"); ?>';
                    } else if (diff < 3600) {
                        var mins = Math.floor(diff / 60);
                        timeAgo = mins + ' <?php echo __("min ago"); ?>';
                    } else if (diff < 86400) {
                        var hours = Math.floor(diff / 3600);
                        timeAgo = hours + ' <?php echo __("hours ago"); ?>';
                    } else if (diff < 2592000) {
                        var days = Math.floor(diff / 86400);
                        timeAgo = days + ' <?php echo __("days ago"); ?>';
                    } else {
                        timeAgo = date.toLocaleDateString();
                    }

                    var formattedDate = date.toLocaleString();
                    return '<small class="text-muted" title="' + formattedDate + '" data-toggle="tooltip"><i class="far fa-clock"></i> ' + timeAgo + '</small>';
                }
        };

        // objects/pluginsAvailable.json.php always returns every plugin in one shot (no real pagination/search/sort),
        // and the filters (applyPluginFilters()) show/hide the <tr> elements directly, so every row must stay rendered
        // in the DOM at once (paging: false). The HTML is built only for display: DataTables also renders for
        // sorting/filtering, and the "switch" formatter may enable a required plugin.
        // hidden column with the position of the row's group; recalculated by DataTables on every sort
        $.fn.dataTable.ext.order['plugin-group'] = function(settings) {
            return pluginGroupPositions(settings.aoData.map(function(item) {
                return item._aData;
            }), pluginGrouping.by);
        };
        avideoDataTable("#grid", {
            paging: false,
            dom: 't',
            autoWidth: false,
            order: [[1, 'asc']],
            orderFixed: { pre: [[4, 'asc']] },
            columns: [
                {
                    data: 'enabled', className: 'plugin-switch-cell',
                    render: function(data, type, row) {
                        return type === 'display' ? pluginFormatters.switch(row) : (row.enabled ? 1 : 0);
                    }
                },
                {
                    data: 'name', className: 'plugin-name-cell',
                    render: function(data, type, row) {
                        return type === 'display' ? pluginFormatters.plugin(row) : String(row.name || '').toLowerCase();
                    }
                },
                {
                    data: 'modified', className: 'hidden-sm hidden-xs',
                    render: function(data, type, row) {
                        // sort/type need a real timestamp - the "X days ago" display text has no chronological meaning
                        if (type === 'sort' || type === 'type') {
                            if (!row.modified || row.modified === '' || row.modified === '0000-00-00 00:00:00') {
                                return -1;
                            }
                            var t = new Date(row.modified).getTime();
                            return isNaN(t) ? -1 : t;
                        }
                        return pluginFormatters.modified(null, row);
                    }
                },
                {
                    data: null, orderable: false, className: 'plugin-actions-cell',
                    render: function(data, type, row) {
                        return type === 'display' ? pluginFormatters.commands(null, row) : '';
                    }
                },
                { data: null, visible: false, defaultContent: '', orderDataType: 'plugin-group', type: 'num' }
            ],
            createdRow: function(tr, row) {
                $(tr).toggleClass('plugin-row-enabled', !!row.enabled).toggleClass('plugin-row-disabled', !row.enabled).toggleClass('plugin-row-deprecated', !!row.isDeprecated);
            },
            ajax: function(data, callback, settings) {
                $.ajax({
                    url: "<?php echo $global['webSiteRootURL'] . "objects/pluginsAvailable.json.php"; ?>",
                    dataType: 'json',
                    success: function(json) {
                        callback({ data: (json && json.rows) ? json.rows : [] });
                    },
                    error: function() {
                        callback({ data: [] });
                        avideoToastError(pluginManagerText.loadError);
                    }
                });
            },
        });

        // Delegated, one-time bindings (namespaced) instead of grid.find(...).on(...) inside draw.dt: DataTables
        // reuses/reorders the same <tr> elements across sorts, so re-binding on every draw stacked a new handler
        // each time, firing the AJAX call / opening the modal once per past sort for a single click.
        var grid = $("#grid");
        grid.off('change.pluginmgr', '.pluginSwitch').on('change.pluginmgr', '.pluginSwitch', function(e) {
            var row = grid.DataTable().row($(this).closest('tr')).data();
            var this_ = $(this);
            var wasEnabled = !!row.enabled;
            this_.prop('disabled', true);
            modal.showPleaseWait();
            $.ajax({
                url: webSiteRootURL + 'objects/pluginSwitch.json.php',
                data: {
                    "uuid": row.uuid,
                    "name": row.name,
                    "dir": row.dir,
                    "enable": $('#enable' + row.uuid).is(":checked"),
                    "globalToken": globalToken
                },
                type: 'post',
                success: function(response) {
                    if (!response || response.error) {
                        this_.prop('checked', wasEnabled);
                        avideoResponse(response || {error: true, msg: pluginManagerText.switchError});
                        return;
                    }
                    if (this_.data("pname") == "WWBNIndex") {
                        $.ajax({
                            url: "<?= $global['webSiteRootURL']; ?>plugin/WWBNIndex/ajax.php",
                            data: {
                                "action": "changePluginStatus",
                                "enabled": this_.is(":checked")
                            },
                            type: "post",
                            success: function(response) {
                                window.location.reload();
                            },
                            error: function() {
                                avideoToastError(__('WWBN indexing status could not be updated. Reload the page and sign in again if needed.'));
                            }
                        });
                    } else {
                        pluginSwitchedUuid = row.uuid;
                        $("#grid").bootgrid('reload');
                    }
                },
                error: function() {
                    this_.prop('checked', wasEnabled);
                    avideoToastError(pluginManagerText.switchError);
                },
                complete: function() {
                    this_.prop('disabled', false);
                    modal.hidePleaseWait();
                }
            });
        });
        grid.off('click.pluginmgr', '.command-edit').on('click.pluginmgr', '.command-edit', function(e) {
            var row = grid.DataTable().row($(this).closest('tr')).data();
            $('#inputPluginId').val(row.id);
            $('#pluginsFormModalName').text(row.name);
            $('#pluginsFormModalMeta').html(pluginParamsModalMeta(row));
            $('#pluginParamsSearch').val('');
            // jsonToForm() also fills the Code tab (#inputData), so going back to the Visual tab applies nothing.
            jsonToForm(row.data_object, row.data_object_helper, row.data_object_info, {description: pluginDescriptionHTML(row)});
            $('#pluginParamsVisualTab').tab('show');
            $('#pluginsFormModal').modal('show');
            $('#pluginsFormModal .modal-body').scrollTop(0);
        });
        grid.off('click.pluginmgr', '.command-sql').on('click.pluginmgr', '.command-sql', function(e) {
            var row = grid.DataTable().row($(this).closest('tr')).data();
            $('#inputPluginId').val(row.id);
            $('#inputData').val(JSON.stringify(row.data_object));
            modal.showPleaseWait();
            $.ajax({
                url: webSiteRootURL + 'objects/pluginRunDatabaseScript.json.php',
                data: {
                    "name": row.name,
                    "globalToken": '<?php echo getToken(300); ?>'
                },
                type: 'post',
                success: function(response) {
                    if (response.error) {
                        avideoAlertError(response.msg);
                    } else {
                        $("#grid").bootgrid('reload');
                    }
                    modal.hidePleaseWait();
                }
            });
        });
        grid.off('click.pluginmgr', '.command-update').on('click.pluginmgr', '.command-update', function(e) {
            var row = grid.DataTable().row($(this).closest('tr')).data();
            $('#inputPluginId').val(row.id);
            $('#inputData').val(JSON.stringify(row.data_object));
            modal.showPleaseWait();
            $.ajax({
                url: webSiteRootURL + 'objects/pluginRunUpdateScript.json.php',
                data: {
                    name: row.name,
                    uuid: row.uuid
                },
                type: 'post',
                success: function(response) {
                    modal.hidePleaseWait();
                    $("#grid").bootgrid('reload');
                    avideoResponse(response);
                }
            });
        });

        grid.on("draw.dt", function() {
            try {
                $('[data-toggle="tooltip"], .tooltip').tooltip("hide");
            } catch (error) {

            }
            setTimeout(function() {
                $('[data-toggle="tooltip"]').tooltip({
                    container: 'body',
                    html: true
                });
            }, 500);
            // filters must be re-applied after every draw (sort/reload), not just once after the initial ajax load,
            // otherwise a sort/reload could silently drop the currently active tag filter
            updatePluginFilterCounts();
            applyPluginFilters();
            if (pluginSwitchedUuid) {
                var switched = document.getElementById('enable' + pluginSwitchedUuid);
                pluginSwitchedUuid = '';
                if (switched && $(switched).is(':visible')) {
                    $(switched).closest('tr')[0].scrollIntoView({ block: 'center' });
                    switched.focus({ preventScroll: true });
                }
            }

            if ($(".command-edit[data-pname=WWBNIndex]").length > 0) {
                $(".command-edit[data-pname=WWBNIndex]").remove();
            }
            <?php
            if ($wwbnIndexPlugin) {
            ?>
            <?php
                include("{$global['systemRootPath']}plugin/WWBNIndex/script.js");
            }
            ?>
        });
        $('#upload').click(function(evt) {
            //$('#pluginsImportFormModal').modal();
            avideoModalIframeSmall(webSiteRootURL + 'view/managerPluginUpload.php');
        });
        function getPluginsNeedingUpdate() {
            // paging is off on this grid, so every loaded row is always "current" - read the DataTable
            // directly instead of the bootgrid bridge's page-scoped getCurrentRows() contract.
            var rows = $('#grid').DataTable().rows().data().toArray();
            return rows.filter(function(row) {
                return row.hasOwnProperty('installedPlugin') && row.installedPlugin.hasOwnProperty('pluginversion') && row.installedPlugin.pluginversion != row.pluginversion;
            });
        }
        function updatePluginsSequentially(rows, index, updated, failed) {
            if (index >= rows.length) {
                modal.hidePleaseWait();
                $("#grid").bootgrid('reload');
                if (failed.length) {
                    avideoAlertError(updated.length + " <?php echo __("plugin(s) updated"); ?>, " + failed.length + " <?php echo __("failed"); ?>: " + failed.join(', '));
                } else {
                    avideoToastSuccess(updated.length + " <?php echo __("plugin(s) updated successfully!"); ?>");
                }
                return;
            }
            var row = rows[index];
            modal.setText("<?php echo __("Updating"); ?> " + row.name + " (" + (index + 1) + "/" + rows.length + ")...");
            modal.setProgress(Math.round((index / rows.length) * 100));
            $.ajax({
                url: webSiteRootURL + 'objects/pluginRunUpdateScript.json.php',
                data: {
                    name: row.name,
                    uuid: row.uuid
                },
                type: 'post',
                success: function(response) {
                    if (response && response.error) {
                        failed.push(row.name);
                    } else {
                        updated.push(row.name);
                    }
                },
                error: function() {
                    failed.push(row.name);
                },
                complete: function() {
                    updatePluginsSequentially(rows, index + 1, updated, failed);
                }
            });
        }
        $('#updateAllPluginsBtn').click(async function(evt) {
            var rows = getPluginsNeedingUpdate();
            if (!rows.length) {
                avideoToastSuccess("<?php echo __("All plugins are already up to date!"); ?>");
                return;
            }
            var confirmed = await avideoConfirm(rows.length + " <?php echo __("plugin(s) will be updated. Continue?"); ?>");
            if (!confirmed) {
                return;
            }
            modal.showPleaseWait();
            updatePluginsSequentially(rows, 0, [], []);
        });
        $.ajax({
            url: 'https://streamphp.com/marketplace/plugins.json?jsonp=1',
            dataType: 'jsonp',
            success: function(response) {
                for (i = 0; i < response.rows.length; i++) {
                    var r = response.rows[i];
                    createPluginStoreList('https://youphptube.b-cdn.net/marketplace/' + r.images[0], r.name, r.price, r.description);
                }
            }
        });

    });

    function createPluginStoreList(src, name, price, description) {
        var intPrice = Math.floor(price);
        //var cents = Math.ceil((price - intPrice) * 100);
        var $li = $('#pluginStoreListModel').clone();
        $li.removeClass("hidden").attr("id", "");
        $li.find('.panel-title').text(name);
        $li.find('.int').text(intPrice);
        $li.find('.cents').text("99");
        $li.find('.desc').html(description);
        $li.find('.img').attr("src", src);
        $('#pluginStoreList').append($li);
        // increment the panel count
        panelCount++;

        // if 4 panels have been added, append a clearfix div and reset the counter
        if (panelCount % 4 === 0) {
            $('#pluginStoreList').append('<div class="clearfix"></div>');
        }
    }
</script>
