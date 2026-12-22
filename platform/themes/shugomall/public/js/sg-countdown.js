(function () {
    'use strict';

    var counters = document.querySelectorAll('.sg-countdown[data-sg-ends-at]');

    if (! counters.length) {
        return;
    }

    function parseTime(value) {
        var time = Date.parse(value);

        return isNaN(time) ? null : time;
    }

    function pad(value) {
        return value < 10 ? '0' + value : String(value);
    }

    function formatRemaining(remainingMs) {
        var totalSeconds = Math.floor(remainingMs / 1000);

        if (totalSeconds < 0) {
            totalSeconds = 0;
        }

        var seconds = totalSeconds % 60;
        var minutes = Math.floor(totalSeconds / 60) % 60;
        var hours = Math.floor(totalSeconds / 3600) % 24;
        var days = Math.floor(totalSeconds / 86400);

        if (days > 0) {
            return days + 'd ' + pad(hours) + 'h ' + pad(minutes) + 'm ' + pad(seconds) + 's';
        }

        return pad(Math.floor(totalSeconds / 3600)) + ':' + pad(minutes) + ':' + pad(seconds);
    }

    Array.prototype.forEach.call(counters, function (counter) {
        var endsAtMs = parseTime(counter.getAttribute('data-sg-ends-at'));

        if (endsAtMs === null) {
            return;
        }

        var serverNowMs = parseTime(counter.getAttribute('data-sg-server-now'));

        if (serverNowMs === null) {
            serverNowMs = Date.now();
        }

        var offset = serverNowMs - Date.now();
        var display = counter.querySelector('.sg-countdown__display');
        var badge = counter.querySelector('.sg-countdown__badge');
        var intervalId = null;

        function render() {
            var nowMs = Date.now() + offset;
            var remainingMs = endsAtMs - nowMs;

            if (remainingMs <= 0) {
                if (display) {
                    display.textContent = '00:00:00';
                }

                counter.classList.remove('sg-countdown--urgent');

                if (badge) {
                    badge.hidden = true;
                }

                if (intervalId !== null) {
                    window.clearInterval(intervalId);
                    intervalId = null;
                }

                return;
            }

            if (display) {
                display.textContent = formatRemaining(remainingMs);
            }

            if (remainingMs < 3600000) {
                counter.classList.add('sg-countdown--urgent');

                if (badge) {
                    badge.hidden = false;
                }
            } else {
                counter.classList.remove('sg-countdown--urgent');

                if (badge) {
                    badge.hidden = true;
                }
            }
        }

        render();

        if (endsAtMs - (Date.now() + offset) > 0) {
            intervalId = window.setInterval(render, 1000);
        }
    });
})();
