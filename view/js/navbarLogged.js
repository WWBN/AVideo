
var seachFormIsRunning = 0;
var youTubeMenuIsOpened = false;
var youTubeMenuIsCompressed = false;
var sidebarAnimationTimeout;

$(document).ready(function () {
    setTimeout(function () {
        $('.nav li.navsub-toggle a:not(.selected) + ul').hide();
        var navsub_toggle_selected = $('.nav li.navsub-toggle a.selected');
        navsub_toggle_selected.next().show();
        navsub_toggle_selected = navsub_toggle_selected.parent();

        var navsub_toggle_selected_stop = 24;
        while (navsub_toggle_selected.length) {
            if ($.inArray(navsub_toggle_selected.prop('localName'), ['li', 'ul']) == -1)
                break;
            if (navsub_toggle_selected.prop('localName') == 'ul') {
                navsub_toggle_selected.show().prev().addClass('selected');
            }
            navsub_toggle_selected = navsub_toggle_selected.parent();

            navsub_toggle_selected_stop--;
            if (navsub_toggle_selected_stop < 0)
                break;
        }
    }, 500);


    $('.nav').on('click', 'li.navsub-toggle a:not(.selected)', function (e) {
        var a = $(this),
            b = a.next();
        if (b.length) {
            e.preventDefault();

            a.addClass('selected');
            b.slideDown();

            var c = a.closest('.nav').find('li.navsub-toggle a.selected').not(a).removeClass('selected').next();

            if (c.length)
                c.slideUp();
        }
    });

    $('#searchForm').on('submit', function (event) {
        if (seachFormIsRunning) {
            event.preventDefault();
            return false;
        }
        seachFormIsRunning = 1;
        var str = $('#searchFormInput').val();
        if (isMediaSiteURL(str)) {
            event.preventDefault();
            console.log("searchForm is URL " + str);
            seachFormPlayURL(str);
            return false;
        } else {
            console.log("searchForm submit " + str);
            this.submit();
            //document.location = webSiteRootURL + "?search=" + str;
        }
    });

    $('#buttonMenu').on("click.sidebar", function (event) {
        event.stopPropagation();
        YPTSidebarBeginInteraction();
        YPTSidebarToggle();
    });
    $("#sidebar").on("click", function (event) {
        event.stopPropagation();
    });
    $("#buttonSearch").click(function (event) {
        event.stopPropagation();
        if (isSearchOpen()) {
            modal.showPleaseWait();
            //closeSearchMenu();
        } else {
            openSearchMenu();
        }
    });
    $("#buttonMyNavbar").click(function (event) {
        event.stopPropagation();
        if (isMyNMavbarOpen()) {
            console.log("buttonMyNavbar logged 1");
            closeRightMenu();
        } else {
            console.log("buttonMyNavbar logged 2");
            openRightMenu();
        }
    });
    $('#mysearch').on('show.bs.collapse', function (event) {
        if (event.target !== this || !isScreeWidthCollapseSize()) return;
        closeLeftMenu();
        closeRightMenu();
        var navbar = document.getElementById('mainNavBar');
        if (navbar) navbar.style.setProperty('--navbar-menu-background', getComputedStyle(navbar).backgroundColor);
    }).on('shown.bs.collapse', function (event) {
        if (event.target === this && isScreeWidthCollapseSize()) $('#searchFormInput').trigger('focus');
    });
    $('#buttonMyNavbar').attr({'aria-controls': 'myNavbar', 'aria-expanded': 'false'});
    $(document).on('click.mobileNavbar', function (event) {
        if (isScreeWidthCollapseSize() && !$(event.target).closest('#myNavbar, #buttonMyNavbar').length) {
            closeRightMenu();
        }
    }).on('keydown.mobileNavbar', function (event) {
        if (event.key === 'Escape' && isScreeWidthCollapseSize() && isMyNMavbarOpen()) {
            closeRightMenu();
            $('#buttonMyNavbar').trigger('focus');
        }
    });
    var wasMobile = true;
    $(window).resize(function () {
        if ($(window).width() > 767) {
            // Window is bigger than 767 pixels wide - show search again, if autohide by mobile.
            if (wasMobile) {
                wasMobile = false;
            }
        }
        if ($(window).width() < 767) {
            // Window is smaller 767 pixels wide - show search again, if autohide by mobile.
            if (wasMobile == false) {
                wasMobile = true;
            }
        }
    });

    $(window).resize(function () {
        if (!isScreeWidthCollapseSize()) {
            $('#myNavbar').removeClass('mobile-navbar-open');
            $('#buttonMyNavbar').attr('aria-expanded', 'false');
            $("#myNavbar").css({ display: '' });
            $("#myNavbar").removeClass('animate__bounceOutRight');
            var selector = '#buttonMyNavbar svg';
            $(selector).removeClass('active');
            $(selector).attr('aria-expanded', 'false');

            $("#mysearch").css({ display: '' });
        }
    });
});

function isScreeWidthCollapseSize() {
    return $('body').width() <= 767;
}

async function closeLeftMenu() {
    var selector = '#buttonMenu svg';
    $(selector).removeClass('active');
    YPTSidebarClose();
}
async function openLeftMenu() {
    if (isScreeWidthCollapseSize()) {
        closeRightMenu();
        closeSearchMenu();
    }
    YPTSidebarOpen();
}

async function closeRightMenu() {
    var selector = '#buttonMyNavbar svg';
    $(selector).removeClass('active');
    $('#buttonMyNavbar').attr('aria-expanded', 'false');
    $("#myNavbar").removeClass('mobile-navbar-open animate__bounceInRight animate__bounceOutRight').hide();
}
async function openRightMenu() {
    if (isScreeWidthCollapseSize()) {
        closeLeftMenu();
        closeSearchMenu();
    }
    var selector = '#buttonMyNavbar svg';
    $(selector).addClass('active');
    $('#buttonMyNavbar').attr('aria-expanded', 'true');
    var navbar = document.getElementById('mainNavBar');
    if (navbar) {
        navbar.style.setProperty('--navbar-menu-background', getComputedStyle(navbar).backgroundColor);
        navbar.style.setProperty('--navbar-menu-top', navbar.getBoundingClientRect().bottom + 'px');
    }
    $("#myNavbar").removeClass('animate__bounceOutRight').addClass('mobile-navbar-open').show();
}

async function closeSearchMenu() {
    $("#mysearch").hide();
}
async function openSearchMenu() {
    if (isScreeWidthCollapseSize()) {
        closeLeftMenu();
        closeRightMenu();
    }
    $("#mysearch").show();
}

async function seachFormPlayURL(url) {
    modal.showPleaseWait();
    $.ajax({
        url: webSiteRootURL + 'view/url2Embed.json.php',
        method: 'POST',
        data: {
            'url': url
        },
        success: function (response) {
            seachFormIsRunning = 0;
            if (response.error) {
                modal.hidePleaseWait();
                avideoToast(response.msg);
            } else {
                if (typeof linksToEmbed === 'function') {
                    document.location = response.playEmbedLink;
                } else
                    if (typeof flixFullScreen == 'function') {
                        flixFullScreen(response.playEmbedLink, response.playLink);
                        modal.hidePleaseWait();
                    } else {
                        document.location = response.playLink;
                    }
            }
        }
    });
}

function isSearchOpen() {
    return $("#mysearch").is(":visible");
}
function isMyNMavbarOpen() {
    return $('#myNavbar').is(':visible');
}
async function YPTSidebarToggle() {
    if (YPTSidebarIsOpen()) {
        closeLeftMenu()
    } else {
        openLeftMenu();
    }
}
function YPTSidebarIsOpen() {
    return $('body').hasClass('youtube');
}

function YPTSidebarBeginInteraction() {
    clearTimeout(sidebarAnimationTimeout);
    $('body').addClass('sidebarAnimating');
    sidebarAnimationTimeout = setTimeout(function () {
        $('body').removeClass('sidebarAnimating');
        flickityReload();
    }, 250);
}

async function YPTSidebarOpen() {
    var selector = '#buttonMenu svg';
    $(selector).addClass('active');
    $('#buttonMenu').attr('aria-expanded', 'true');
    $('body').addClass('youtube');
    $("#sidebar").removeClass('animate__animated animate__bounceInLeft animate__bounceOutLeft');
    $("#sidebar").show();
    Cookies.set("menuOpen", true, avideoCookieOptions(365));
    flickityReload();
    youTubeMenuIsOpened = true;
}

async function flickityReload() {
    var flickityEnabledElements = $('.flickity-enabled');
    if (flickityEnabledElements.data('flickity')) {
        // Execute the 'reposition' method only if Flickity is enabled
        flickityEnabledElements.flickity('resize');
    }
}

async function YPTSidebarClose() {
    $('#buttonMenu').attr('aria-expanded', 'false');
    $('#buttonMenu svg').removeClass('active');
    $("#sidebar").removeClass('animate__animated animate__bounceInLeft animate__bounceOutLeft');
    Cookies.set("menuOpen", false, avideoCookieOptions(365));
    $('body').removeClass('youtube');
    $("#sidebar").hide();
    YPTSidebarUncompress();
    youTubeMenuIsOpened = false;
}


async function YPTSidebarCompress() {
    Cookies.set("menuCompressed", true, avideoCookieOptions(365));
    $('body').addClass('compressedMenu');
    flickityReload();
    youTubeMenuIsCompressed = true;
}
async function YPTSidebarUncompress() {
    Cookies.set("menuCompressed", false, avideoCookieOptions(365));
    $('body').removeClass('compressedMenu');
    flickityReload();
    youTubeMenuIsCompressed = false;
}

function YPTSidebarIsCompressed() {
    return $('body').hasClass('compressedMenu');
}

async function YPTSidebarCompressToggle() {
    YPTSidebarBeginInteraction();
    if (YPTSidebarIsCompressed()) {
        YPTSidebarUncompress();
    } else {
        YPTSidebarCompress();
    }
}

async function YPTHidenavbar() {
    if (typeof inIframe == 'undefined') {
        setTimeout(function () {
            YPTHidenavbar()
        }, 500);
    } else {
        if (inIframe()) {
            $("#mainNavBar").hide();
            $("body").css("padding-top", "0");
        }
    }
}

$(document).ready(function () {
    // Initialization must not animate, schedule a close, or overwrite preferences.
    var restored = $('body').hasClass('sidebarLayout');
    youTubeMenuIsOpened = restored ? YPTSidebarIsOpen() : Cookies.get("menuOpen") === "true" && !inIframe();
    youTubeMenuIsCompressed = youTubeMenuIsOpened && (restored ? YPTSidebarIsCompressed() : Cookies.get("menuCompressed") === "true");
    $('body').addClass('sidebarLayout').removeClass('sidebarAnimating');
    $('#sidebar').removeClass('animate__animated animate__bounceInLeft animate__bounceOutLeft');
    $('body').toggleClass('youtube', youTubeMenuIsOpened);
    $('body').toggleClass('compressedMenu', youTubeMenuIsCompressed);
    $('#sidebar').toggle(youTubeMenuIsOpened);
    $('#buttonMenu svg').toggleClass('active', youTubeMenuIsOpened);
    $('#buttonMenu').attr('aria-expanded', String(youTubeMenuIsOpened));

    setTimeout(function () {
        flickityReload();
    }, 5000);
});

// Native horizontal scrolling keeps plugin buttons intact, including text-only actions.
$(function () {
    var strip = document.getElementById('myNavbar');
    if (!strip) return;
    var $strip = $(strip);
    var $previous = $('#lastItemOnMenu > .navbarScrollPrevious');
    var $next = $('#lastItemOnMenu > .navbarScrollNext');
    var frame;
    function updateArrows() {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(function () {
            var $arrows = $previous.add($next);
            if (isScreeWidthCollapseSize()) {
                $arrows.prop('hidden', true);
                return;
            }
            // Measure with the arrows hidden: they shrink the strip by less than their own width
            // (the search box shrinks too), so estimating from the layout with arrows made them
            // appear and disappear on every frame at some window widths.
            var scrollLeft = strip.scrollLeft;
            $arrows.prop('hidden', true);
            var overflowing = strip.scrollWidth > strip.clientWidth + 1;
            $arrows.prop('hidden', !overflowing);
            if (overflowing && strip.scrollLeft !== scrollLeft) strip.scrollLeft = scrollLeft;
            updateArrowStates();
        });
    }
    function updateArrowStates() {
        $previous.prop('disabled', strip.scrollLeft <= 1);
        $next.prop('disabled', strip.scrollLeft + strip.clientWidth >= strip.scrollWidth - 1);
    }
    $previous.add($next).on('click', function () {
        closePopups();
        strip.scrollBy({left: (this === $previous[0] ? -1 : 1) * Math.max(120, strip.clientWidth * .7),
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'});
    });
    // Fixed positioning escapes overflow clipping without moving plugin menu elements.
    function positionMenu($menu, anchor) {
        $menu.data('navbarScrollAnchor', anchor);
        var rect = anchor.getBoundingClientRect();
        var bounds = strip.getBoundingClientRect();
        var navbarBounds = document.getElementById('mainNavBar').getBoundingClientRect();
        var availableLeft = Math.max(0, navbarBounds.left) + 8;
        var availableRight = Math.min(window.innerWidth, navbarBounds.right) - 8;
        var availableWidth = Math.max(0, availableRight - availableLeft);
        var width = Math.min($menu.outerWidth() || $menu.find('.select2-dropdown').outerWidth() || rect.width, availableWidth);
        var left = Math.max(availableLeft, Math.min(rect.left, bounds.right - width, availableRight - width));
        $menu.css({position: 'fixed', left: left, right: 'auto', top: rect.bottom + 4, bottom: 'auto',
            maxWidth: availableWidth, maxHeight: Math.max(0, window.innerHeight - rect.bottom - 12)});
    }
    function syncDropdowns() {
        $strip.find('.dropdown-menu').each(function () {
            var $menu = $(this);
            var $parent = $menu.parent();
            if ($parent.hasClass('open')) {
                if (!$menu.hasClass('navbarScrollDropdown')) {
                    $menu.data('navbarOriginalStyle', $menu.attr('style') || '').addClass('navbarScrollDropdown');
                }
                var $toggle = $parent.find('[data-toggle="dropdown"]').filter(':visible').first();
                positionMenu($menu, $toggle[0] || $parent[0]);
            } else if ($menu.hasClass('navbarScrollDropdown')) {
                $menu.removeClass('navbarScrollDropdown').attr('style', $menu.data('navbarOriginalStyle'));
            }
        });
    }
    $strip.on('shown.bs.dropdown hidden.bs.dropdown', syncDropdowns);
    // Plugins can toggle .open directly or consume Bootstrap events on their wrappers.
    var dropdownObserver = new MutationObserver(function (records) {
        if (records.some(function (record) {
            return record.type === 'childList' || (record.target.matches('.btn-group, .dropdown, .dropup') &&
                !record.target.matches('.dropdown-menu'));
        })) syncDropdowns();
    });
    dropdownObserver.observe(strip, {subtree: true, childList: true, attributes: true, attributeFilter: ['class']});
    syncDropdowns();
    function closePopups() {
        $strip.find('.open > [data-toggle="dropdown"]').dropdown('toggle');
        $strip.find('select.select2-hidden-accessible').each(function () { $(this).select2('close'); });
    }
    $strip.on('scroll', function () {
        $strip.find('.navbarScrollDropdown:visible').each(function () {
            var anchor = $(this).data('navbarScrollAnchor');
            if (anchor) positionMenu($(this), anchor);
        });
        updateArrowStates();
    });
    // Select2's default dropdown parent may be inside the scroller, too.
    $strip.on('select2:open', 'select', function () {
        var select = this;
        requestAnimationFrame(function () {
            var $popup = $(select).parent().children('.select2-container--open').filter(function () {
                return $(this).find('.select2-dropdown').length;
            });
            $popup.addClass('navbarScrollDropdown');
            positionMenu($popup, $(select).next('.select2-container')[0] || select);
        });
    });
    $(window).on('resize.navbarScroll', function () { closePopups(); updateArrows(); });
    if (typeof ResizeObserver !== 'undefined') {
        var observer = new ResizeObserver(updateArrows);
        observer.observe(strip);
        if (strip.firstElementChild) observer.observe(strip.firstElementChild);
        observer.observe(document.getElementById('lastItemOnMenu'));
    }
    updateArrows();
});

// Dropdown tooltips open to the side so their menus remain unobstructed.
$(function () {
    var navbar = document.getElementById('mainNavBar');
    if (!navbar) return;
    function prepareTooltip(event) {
        var trigger = event.target.closest('[data-toggle="tooltip"]');
        if (!trigger || !navbar.contains(trigger) || trigger.closest('#sidebar')) return;
        var $trigger = $(trigger);
        var toggle = trigger.closest('[data-toggle="dropdown"]') || trigger.querySelector('[data-toggle="dropdown"]');
        var placement = 'bottom';
        if (toggle && !trigger.closest('.dropdown-menu')) {
            var rect = toggle.getBoundingClientRect();
            var bounds = navbar.getBoundingClientRect();
            placement = bounds.right - rect.right >= rect.left - bounds.left ? 'right' : 'left';
        }
        $trigger.attr('data-placement', placement).attr('data-container', 'body');
        $trigger.data('placement', placement).data('container', 'body');
        var tooltip = $trigger.data('bs.tooltip');
        if (tooltip) {
            tooltip.options.placement = placement;
            tooltip.options.container = 'body';
            tooltip.options.viewport = {selector: 'body', padding: 8};
            tooltip.tip().addClass('navbarTooltip');
        }
    }
    navbar.addEventListener('mouseover', prepareTooltip, true);
    navbar.addEventListener('focusin', prepareTooltip, true);
    $(navbar).on('show.bs.tooltip', '[data-toggle="tooltip"]', prepareTooltip);
});

$(function () {
    var button = document.getElementById('filterButton');
    var panel = document.getElementById('searchFilterPanel');
    if (!button || !panel) return;
    var $panel = $(panel);
    var $dropdown = $('#filterDropdown');
    var $tabs = $panel.find('.filterTabs [data-toggle="tab"]');
    $tabs.on('shown.bs.tab', function() {
        $tabs.attr({'aria-selected': 'false', tabindex: '-1'});
        $(this).attr({'aria-selected': 'true', tabindex: '0'});
        $panel.find('.searchFilterBody').scrollTop(0);
    }).on('keydown', function(event) {
        var index = $tabs.index(this);
        if (event.key === 'ArrowRight') index++;
        else if (event.key === 'ArrowLeft') index--;
        else if (event.key === 'Home') index = 0;
        else if (event.key === 'End') index = $tabs.length - 1;
        else return;
        event.preventDefault();
        var tab = $tabs.get((index + $tabs.length) % $tabs.length);
        $(tab).tab('show');
        tab.focus();
    });
    function positionFilters() {
        if (!$dropdown.hasClass('show')) return;
        var rect = button.getBoundingClientRect();
        var bounds = document.getElementById('mainNavBar').getBoundingClientRect();
        var right = Math.min(window.innerWidth, bounds.right) - 8;
        var width = Math.min(560, right - Math.max(8, bounds.left + 8));
        var top = Math.max(rect.bottom, bounds.bottom) + 8;
        $(panel).css({width: width, left: Math.max(8, Math.min(rect.left, right - width)),
            right: 'auto', top: top, maxHeight: Math.max(0, Math.min(640, window.innerHeight - top - 8))});
    }
    function closeFilters(restoreFocus) {
        $dropdown.removeClass('show');
        button.setAttribute('aria-expanded', 'false');
        panel.setAttribute('aria-hidden', 'true');
        if (restoreFocus) button.focus();
    }
    $(button).on('click.searchFilters', function (event) {
        event.preventDefault();
        if ($dropdown.hasClass('show')) {
            closeFilters(false);
        } else {
            $dropdown.addClass('show');
            button.setAttribute('aria-expanded', 'true');
            panel.setAttribute('aria-hidden', 'false');
            positionFilters();
        }
    });
    $(panel).find('.searchFilterClose').on('click', function () { closeFilters(true); });
    document.addEventListener('click', function (event) {
        if ($dropdown.hasClass('show') && !panel.contains(event.target) && !button.contains(event.target)) {
            closeFilters(false);
        }
    }, true);
    $(document).on('keydown.searchFilters', function (event) {
        if (!$dropdown.hasClass('show')) return;
        if (event.key === 'Escape') { event.preventDefault(); closeFilters(true); }
    });
    $(window).on('resize.searchFilters', positionFilters);
    $('#mysearch').on('hide.bs.collapse', function () { closeFilters(false); });
    if (typeof ResizeObserver !== 'undefined') {
        var observer = new ResizeObserver(positionFilters);
        observer.observe(document.getElementById('mainNavBar'));
    }
});
