/**
 * Student photo cropper.
 *
 * Draws the chosen image onto a square canvas that the user can drag and zoom, then
 * hands the canvas contents to the form as a data URL. No third-party library: the app
 * already loads Bootstrap from a CDN, and a child's photograph should not depend on one
 * more external script being reachable.
 *
 * The output is a suggestion, not a guarantee — the server decodes, re-draws and
 * re-encodes whatever arrives (see App\Services\StudentPhotoService).
 */
(function () {
    'use strict';

    var OUT = 512;   // matches StudentPhotoService::SIZE

    function setup(root) {
        var id     = root.dataset.widget;
        var stage  = document.querySelector('.sp-stage[data-widget="' + id + '"]');
        var form   = document.querySelector('.sp-form[data-widget="' + id + '"]');
        if (!stage || !form) { return; }

        var canvas = stage.querySelector('.sp-canvas');
        var zoom   = stage.querySelector('.sp-zoom');
        var ctx    = canvas.getContext('2d');
        var save   = form.querySelector('.sp-save');
        var field  = form.querySelector('.sp-data');
        var error  = root.closest('.modal-body').querySelector('.sp-error');

        var img = null, scale = 1, minScale = 1, offset = { x: 0, y: 0 }, drag = null;

        function fail(message) {
            error.textContent = message;
            error.classList.remove('d-none');
        }

        function draw() {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            if (!img) { return; }
            var w = img.width * scale, h = img.height * scale;
            ctx.drawImage(img, offset.x, offset.y, w, h);
        }

        function clamp() {
            // Never let the image pull away from the frame and leave a white edge.
            var w = img.width * scale, h = img.height * scale;
            offset.x = Math.min(0, Math.max(canvas.width - w, offset.x));
            offset.y = Math.min(0, Math.max(canvas.height - h, offset.y));
        }

        root.addEventListener('change', function (e) {
            var file = e.target.files && e.target.files[0];
            if (!file) { return; }
            error.classList.add('d-none');

            if (!/^image\//.test(file.type)) { fail('That file is not an image.'); return; }

            var reader = new FileReader();
            reader.onload = function (ev) {
                var loaded = new Image();
                loaded.onload = function () {
                    img = loaded;
                    // Start at the smallest scale that still fills the square.
                    minScale = Math.max(canvas.width / img.width, canvas.height / img.height);
                    scale = minScale;
                    zoom.min = String(minScale);
                    zoom.max = String(minScale * 4);
                    zoom.value = String(minScale);
                    offset.x = (canvas.width - img.width * scale) / 2;
                    offset.y = (canvas.height - img.height * scale) / 2;
                    stage.classList.remove('d-none');
                    save.disabled = false;
                    draw();
                };
                loaded.onerror = function () { fail('That image could not be opened.'); };
                loaded.src = ev.target.result;
            };
            reader.onerror = function () { fail('That file could not be read.'); };
            reader.readAsDataURL(file);
        });

        zoom.addEventListener('input', function () {
            if (!img) { return; }
            // Zoom about the centre, so the face stays where the user put it.
            var cx = (canvas.width / 2 - offset.x) / scale;
            var cy = (canvas.height / 2 - offset.y) / scale;
            scale = parseFloat(zoom.value);
            offset.x = canvas.width / 2 - cx * scale;
            offset.y = canvas.height / 2 - cy * scale;
            clamp(); draw();
        });

        function start(x, y) { if (img) { drag = { x: x - offset.x, y: y - offset.y }; } }
        function move(x, y) {
            if (!drag) { return; }
            offset.x = x - drag.x; offset.y = y - drag.y;
            clamp(); draw();
        }
        function end() { drag = null; }

        canvas.addEventListener('mousedown', function (e) { start(e.offsetX, e.offsetY); });
        window.addEventListener('mousemove', function (e) {
            if (!drag) { return; }
            var r = canvas.getBoundingClientRect();
            move(e.clientX - r.left, e.clientY - r.top);
        });
        window.addEventListener('mouseup', end);

        canvas.addEventListener('touchstart', function (e) {
            var r = canvas.getBoundingClientRect(), t = e.touches[0];
            start(t.clientX - r.left, t.clientY - r.top);
        }, { passive: true });
        canvas.addEventListener('touchmove', function (e) {
            if (!drag) { return; }
            e.preventDefault();
            var r = canvas.getBoundingClientRect(), t = e.touches[0];
            move(t.clientX - r.left, t.clientY - r.top);
        }, { passive: false });
        canvas.addEventListener('touchend', end);

        form.addEventListener('submit', function (e) {
            if (!img) { e.preventDefault(); fail('Choose a photo first.'); return; }
            // Re-render at full output size rather than upscaling the 320px preview.
            var out = document.createElement('canvas');
            out.width = out.height = OUT;
            var octx = out.getContext('2d');
            octx.fillStyle = '#fff';
            octx.fillRect(0, 0, OUT, OUT);
            var k = OUT / canvas.width;
            octx.drawImage(img, offset.x * k, offset.y * k, img.width * scale * k, img.height * scale * k);
            field.value = out.toDataURL('image/jpeg', 0.9);
            save.disabled = true;
            save.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Saving…';
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.sp-file').forEach(setup);
    });
})();
