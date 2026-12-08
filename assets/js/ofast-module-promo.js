/**
 * Ofast Toolkit - Module promo
 * 1. Slide-up "Buy me a malt" popup (bottom-right).
 * 2. Video guide card, placed at the top of the module page.
 *
 * Needs the global `ofastPromo` (ajaxUrl, nonce) from wp_localize_script.
 */
jQuery(function ($) {
    'use strict';

    var STORAGE_KEY = 'ofastModuleVideosCollapsed';

    /* ------------------------------------------------------------
       Small helpers
       ------------------------------------------------------------ */
    function snooze(type) {
        if (typeof ofastPromo === 'undefined') {
            return;
        }
        $.post(ofastPromo.ajaxUrl, {
            action: 'ofast_promo_snooze',
            nonce: ofastPromo.nonce,
            type: type
        });
    }

    function storageGet(key) {
        try {
            return window.localStorage.getItem(key);
        } catch (e) {
            return null;
        }
    }

    function storageSet(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch (e) {
            /* Private mode or blocked storage: the card simply opens next time. */
        }
    }

    /* ------------------------------------------------------------
       1. Popup
       ------------------------------------------------------------ */
    var $popup = $('#ofast-malt-popup');

    if ($popup.length) {
        var autoHideTimer = null;
        var closed = false;

        var slideDown = function () {
            if (closed) {
                return;
            }
            closed = true;
            window.clearTimeout(autoHideTimer);
            $popup.removeClass('is-visible');
        };

        var startAutoHide = function () {
            window.clearTimeout(autoHideTimer);
            autoHideTimer = window.setTimeout(slideDown, 15000);
        };

        // Slide up a moment after the page opens, so it does not fight the page load.
        window.setTimeout(function () {
            $popup.addClass('is-visible');
            startAutoHide();
        }, 2000);

        // Do not hide it while the person is reading it.
        $popup.on('mouseenter focusin', function () {
            window.clearTimeout(autoHideTimer);
        });
        $popup.on('mouseleave focusout', function () {
            if (!closed) {
                startAutoHide();
            }
        });

        // X button: slide down, and stay away for 24 hours.
        $popup.on('click', '.ofast-malt-close', function () {
            slideDown();
            snooze('closed');
        });

        // "I've already supported": slide down, and stay away for 30 days.
        $popup.on('click', '.ofast-malt-done', function () {
            slideDown();
            snooze('supported');
        });

        // Clicking Buy me a malt: the link opens in a new tab; tidy up and stay away for 30 days.
        $popup.on('click', '.ofast-malt-btn', function () {
            slideDown();
            snooze('supported');
        });

        // Escape key closes it too (same as the X button).
        $(document).on('keydown', function (e) {
            if (e.key === 'Escape' && $popup.hasClass('is-visible')) {
                slideDown();
                snooze('closed');
            }
        });
    }

    /* ------------------------------------------------------------
       2. Video guide card
       ------------------------------------------------------------ */
    var $template = $('#ofast-module-video-template');

    if ($template.length) {
        // Some pages already have their own setup video: do not add a second one.
        if ($('#ofast-emailer-video-wrapper, #ofast-inline-video-wrapper').length) {
            $template.remove();
        } else {
            var $card = $template.children('.ofast-module-videos').detach();
            $template.remove();

            // Find the best place on the page.
            var $host = $('.ofast-main').first();
            if ($host.length) {
                $host.prepend($card);
            } else {
                var $wrap = $('#wpbody-content .wrap').first();
                if (!$wrap.length) {
                    $wrap = $('#wpbody-content');
                }
                var $heading = $wrap.children('h1').first();
                if ($heading.length) {
                    $heading.after($card);
                } else {
                    $wrap.prepend($card);
                }
            }

            // Hide / Show (remembered in this browser).
            var $toggle = $card.find('.ofast-mv-toggle');
            var setCollapsed = function (collapsed) {
                $card.toggleClass('is-collapsed', collapsed);
                $toggle.text(collapsed ? 'Show' : 'Hide').attr('aria-expanded', collapsed ? 'false' : 'true');
            };
            setCollapsed(storageGet(STORAGE_KEY) === '1');

            $toggle.on('click', function () {
                var collapsed = !$card.hasClass('is-collapsed');
                setCollapsed(collapsed);
                storageSet(STORAGE_KEY, collapsed ? '1' : '0');
            });

            // Click (or Enter / Space) to play, exactly like the emailer video.
            var play = function ($player) {
                var videoId = String($player.data('video-id') || '');
                if (!/^[A-Za-z0-9_-]+$/.test(videoId)) {
                    return;
                }
                var $iframe = $('<iframe/>', {
                    src: 'https://www.youtube.com/embed/' + encodeURIComponent(videoId) + '?autoplay=1&rel=0',
                    frameborder: '0',
                    allow: 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture',
                    allowfullscreen: 'true',
                    title: 'Ofast Toolkit video'
                });
                $player.empty().removeAttr('role tabindex').append($iframe);
            };

            $card.on('click', '.ofast-mv-player', function () {
                play($(this));
            });
            $card.on('keydown', '.ofast-mv-player', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    play($(this));
                }
            });
        }
    }
});
