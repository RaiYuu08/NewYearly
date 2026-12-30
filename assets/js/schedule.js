/* assets/js/schedule.js — Countdown to Midnight + live schedule highlighting (Role 3).
   Plain vanilla JavaScript, no libraries. The server already renders correct values, so the page
   stays right without JavaScript; this script keeps them ticking and handles the final-seconds and
   "midnight has passed" states. All user text is written with textContent (never innerHTML). */
(function () {
    'use strict';

    var root = document.getElementById('countdown');
    if (!root) {
        return;
    }

    var TARGET = parseInt(root.getAttribute('data-target'), 10);            // midnight, unix seconds
    var EVENT_START = parseInt(root.getAttribute('data-event-start'), 10);  // party start, unix seconds
    var SERVER_NOW = parseInt(root.getAttribute('data-server-now'), 10);    // server clock at render time
    if (!TARGET || !SERVER_NOW) {
        return;
    }

    // The server clock is the reference, so a wrong PC clock cannot skew the countdown.
    var skew = SERVER_NOW - Date.now() / 1000;
    function now() {
        return Date.now() / 1000 + skew;
    }

    var units = {};
    ['days', 'hours', 'minutes', 'seconds'].forEach(function (name) {
        var box = root.querySelector('.nyv-unit[data-unit="' + name + '"]');
        units[name] = {
            value: box ? box.querySelector('.nyv-value') : null,
            label: box ? box.querySelector('.nyv-label') : null
        };
    });
    var startStatus = root.querySelector('[data-role="start-status"]');
    var nowStatus = root.querySelector('[data-role="now-status"]');
    var nowTitle = root.querySelector('[data-role="now-title"]');
    var nextStatus = root.querySelector('[data-role="next-status"]');
    var nextTitle = root.querySelector('[data-role="next-title"]');
    var nextClock = root.querySelector('[data-role="next-clock"]');
    var nextIn = root.querySelector('[data-role="next-in"]');
    var elapsed = root.querySelector('[data-role="elapsed"]');
    var rows = Array.prototype.slice.call(document.querySelectorAll('tr.nyv-activity'));

    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var baseTitle = document.title;
    var celebrated = false;

    function pad(n) {
        return n < 10 ? '0' + n : String(n);
    }

    // Same wording as sched_human_duration() in helpers.php, e.g. "1 day, 2 hours" / "45 seconds".
    function humanDuration(total) {
        var seconds = Math.max(0, Math.floor(total));
        var table = [[86400, 'day'], [3600, 'hour'], [60, 'minute']];
        var parts = [];
        for (var i = 0; i < table.length; i++) {
            var value = Math.floor(seconds / table[i][0]);
            seconds -= value * table[i][0];
            if (value > 0) {
                parts.push(value + ' ' + table[i][1] + (value === 1 ? '' : 's'));
                if (parts.length === 2) {
                    break;
                }
            }
        }
        if (parts.length === 0) {
            return seconds + ' second' + (seconds === 1 ? '' : 's');
        }
        return parts.join(', ');
    }

    function setUnit(name, text, singular, plural) {
        if (units[name].value) {
            units[name].value.textContent = text;
        }
        if (units[name].label) {
            // Compare numerically: the text is zero-padded ("01"), so a string compare would fail.
            units[name].label.textContent = Number(text) === 1 ? singular : plural;
        }
    }

    // Splits whole seconds into days / hours / minutes / seconds.
    function renderTimer(total) {
        var d = Math.floor(total / 86400);
        var h = Math.floor((total % 86400) / 3600);
        var m = Math.floor((total % 3600) / 60);
        var s = total % 60;
        setUnit('days', String(d), 'Day', 'Days');
        setUnit('hours', pad(h), 'Hour', 'Hours');
        setUnit('minutes', pad(m), 'Minute', 'Minutes');
        setUnit('seconds', pad(s), 'Second', 'Seconds');
        return d > 0 ? d + (d === 1 ? ' day ' : ' days ') + pad(h) + ':' + pad(m) + ':' + pad(s)
                    : pad(h) + ':' + pad(m) + ':' + pad(s);
    }

    function renderStartStatus(t) {
        if (!startStatus) {
            return;
        }
        var diff = EVENT_START - t;
        startStatus.textContent = diff > 0
            ? 'Party starts in ' + humanDuration(diff) + '.'
            : 'Party started ' + humanDuration(-diff) + ' ago.';
    }

    // Highlights the activity happening now and names the next one, based on each row's data attributes.
    function renderActivityStatus(t) {
        if (!rows.length) {
            return;
        }
        var current = [];   // activities may overlap, so several can be happening at once
        var next = null;
        rows.forEach(function (tr) {
            var start = parseInt(tr.getAttribute('data-start'), 10);
            var end = parseInt(tr.getAttribute('data-end'), 10);
            var isNow = start <= t && t < end;
            tr.classList.toggle('nyv-now', isNow);
            var badge = tr.querySelector('.nyv-now-badge');
            if (badge) {
                badge.classList.toggle('d-none', !isNow);
            }
            if (isNow) {
                current.push(tr.getAttribute('data-title'));
            }
            if (!next && start > t && tr.getAttribute('data-done') !== '1') {
                next = tr;
            }
        });
        if (nowStatus) {
            nowStatus.classList.toggle('d-none', current.length === 0);
            if (nowTitle) {
                nowTitle.textContent = current.join(', ');
            }
        }
        if (nextStatus) {
            nextStatus.classList.toggle('d-none', !next);
            if (next) {
                if (nextTitle) {
                    nextTitle.textContent = next.getAttribute('data-title');
                }
                if (nextClock) {
                    nextClock.textContent = next.getAttribute('data-clock');
                }
                if (nextIn) {
                    nextIn.textContent = humanDuration(parseInt(next.getAttribute('data-start'), 10) - t);
                }
            }
        }
    }

    // Short confetti burst when the clock strikes twelve (skipped for users who prefer reduced motion).
    function celebrate() {
        if (celebrated || reduceMotion || !document.createElement('canvas').getContext) {
            return;
        }
        celebrated = true;
        var canvas = document.createElement('canvas');
        canvas.className = 'nyv-confetti';
        canvas.setAttribute('aria-hidden', 'true');
        document.body.appendChild(canvas);
        var ctx = canvas.getContext('2d');
        var W = canvas.width = window.innerWidth;
        var H = canvas.height = window.innerHeight;
        var colors = ['#ffd166', '#ef476f', '#06d6a0', '#118ab2', '#ffffff', '#f78c6b'];
        var pieces = [];
        for (var i = 0; i < 160; i++) {
            pieces.push({
                x: Math.random() * W,
                y: -20 - Math.random() * H * 0.6,
                vx: (Math.random() - 0.5) * 2,
                vy: 2 + Math.random() * 3,
                size: 6 + Math.random() * 6,
                rot: Math.random() * Math.PI,
                spin: (Math.random() - 0.5) * 0.3,
                color: colors[i % colors.length]
            });
        }
        var started = Date.now();
        var DURATION = 8000;
        function onResize() {
            W = canvas.width = window.innerWidth;
            H = canvas.height = window.innerHeight;
        }
        window.addEventListener('resize', onResize);
        (function frame() {
            var t = Date.now() - started;
            ctx.clearRect(0, 0, W, H);
            ctx.globalAlpha = Math.max(0, 1 - Math.max(0, t - DURATION + 1000) / 1000); // fade out in the last second
            pieces.forEach(function (p) {
                p.x += p.vx;
                p.y += p.vy;
                p.rot += p.spin;
                if (p.y > H + 20) {
                    p.y = -20;
                    p.x = Math.random() * W;
                }
                ctx.save();
                ctx.translate(p.x, p.y);
                ctx.rotate(p.rot);
                ctx.fillStyle = p.color;
                ctx.fillRect(-p.size / 2, -p.size / 4, p.size, p.size / 2);
                ctx.restore();
            });
            ctx.globalAlpha = 1;
            if (t < DURATION) {
                requestAnimationFrame(frame);
            } else {
                window.removeEventListener('resize', onResize);
                canvas.remove();
            }
        })();
    }

    function tick() {
        var t = now();
        var remaining = TARGET - t;
        if (remaining <= 0) {
            if (!root.classList.contains('is-past')) {
                root.classList.add('is-past');
                root.classList.remove('is-final');
                celebrate();
            }
            if (elapsed) {
                elapsed.textContent = humanDuration(-remaining);
            }
            document.title = 'Happy New Year! | ' + baseTitle;
        } else {
            // Round up so "10" shows for the whole second before it becomes "9".
            var total = Math.ceil(remaining);
            var label = renderTimer(total);
            root.classList.toggle('is-final', remaining <= 10);
            document.title = (remaining <= 10 ? 'Midnight in ' + total + ' s' : label + ' to Midnight') + ' | ' + baseTitle;
        }
        renderStartStatus(t);
        renderActivityStatus(t);
    }

    tick();
    setInterval(tick, 250);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            tick();
        }
    });
})();
