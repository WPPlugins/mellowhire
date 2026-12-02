/* global creativeHire */
(function () {
    'use strict';

    var publicContent = document.querySelector(".creativehire-public");
    var form = document.querySelector('.creativehire-form');
    if (publicContent) {
        var brandingUrl = new URL(creativeHire.ajaxUrl, window.location.href);
        brandingUrl.searchParams.set("action", "creativehire_branding");
        fetch(brandingUrl, { cache: "no-store" }).then(function (response) { return response.json(); }).then(function (result) {
            var data = result.data || {};
            var branding = data.branding;
            if (!branding || !/^#[0-9a-f]{6}$/i.test(branding.accent) || !/^#[0-9a-f]{6}$/i.test(branding.foreground)) return;
            publicContent.classList.add("has-workspace-branding");
            publicContent.style.setProperty("--mh-brand-accent", branding.accent);
            publicContent.style.setProperty("--mh-brand-foreground", branding.foreground);
            if (/^#[0-9a-f]{6}$/i.test(branding.background)) {
                publicContent.setAttribute("data-brand-background", "");
                publicContent.style.setProperty("--mh-brand-background", branding.background);
            }
            if (/^#[0-9a-f]{6}$/i.test(branding.textColor)) {
                publicContent.setAttribute("data-brand-text", "");
                publicContent.style.setProperty("--mh-brand-text", branding.textColor);
            }
            if (/^#[0-9a-f]{6}$/i.test(branding.borderColor)) {
                publicContent.setAttribute("data-brand-border", "");
                publicContent.style.setProperty("--mh-brand-border", branding.borderColor);
            }
            if (["dm-sans", "roboto", "lora"].includes(branding.font)) {
                publicContent.setAttribute("data-brand-font", branding.font);
            }
            if (branding.logo && /^data:image\/(png|jpeg|webp|svg\+xml);base64,[a-z0-9+/]+={0,2}$/i.test(branding.logo)) {
                var region = publicContent.querySelector(".creativehire-public__brand");
                var logo = document.createElement("img");
                logo.src = branding.logo;
                logo.alt = "";
                region.appendChild(logo);
                region.hidden = false;
            }
        }).catch/* global creativeHire */
(function () {});
    }

    if (!form) return;
    var successEl = document.querySelector('.creativehire-form__success');
    var errorEl = document.querySelector('.creativehire-form__error');
    var submitBtn = form.querySelector('.creativehire-form__submit');
    var submitText = form.querySelector('.creativehire-form__submit-text');
    var submitLoading = form.querySelector('.creativehire-form__submit-loading');

    var videoInterview = form.querySelector('[data-creativehire-interview]');
    var interview = videoInterview ? configureInterview(videoInterview) : null;

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (submitBtn.disabled) return;

        errorEl.style.display = 'none';
        errorEl.textContent = '';
        if (interview && !interview.validate()) return;

        var fileInputs = form.querySelectorAll('input[type="file"]');
        for (var i = 0; i < fileInputs.length; i++) {
            var files = fileInputs[i].files;
            for (var j = 0; j < files.length; j++) {
                if (creativeHire.maxFileSize && files[j].size > creativeHire.maxFileSize) {
                    showError(creativeHire.messages.fileTooLarge.replace('%s', function () { return files[j].name; }));
                    return;
                }
            }
        }
        submitBtn.disabled = true;
        submitText.style.display = 'none';
        submitLoading.style.display = 'inline';

        var formData = new FormData(form);
        formData.append('action', 'creativehire_apply');
        formData.append('job_id', form.getAttribute('data-job-id'));
        if (interview) {
            interview.addResponse(formData);
            interview.setSubmitting(true);
        }

        var xhr = new XMLHttpRequest();
        xhr.open('POST', creativeHire.ajaxUrl);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

        xhr.onload = function () {
            submitBtn.disabled = false;
            if (interview) interview.setSubmitting(false);
            submitText.style.display = 'inline';
            submitLoading.style.display = 'none';

            var response;
            try {
                response = JSON.parse(xhr.responseText);
            } catch (_) {
                showError(creativeHire.messages.unexpectedResponse);
                return;
            }

            if (response.success) {
                if (response.data && response.data.upload_warning) {
                    var messageEl = successEl.querySelector('p');
                    if (messageEl) messageEl.textContent = response.data.message;
                }
                if (interview) interview.close();
                form.style.display = 'none';
                successEl.style.display = 'block';
                successEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            } else {
                showError(response.data && response.data.message ? response.data.message : creativeHire.messages.genericError);
            }
        };

        xhr.onerror = function () {
            submitBtn.disabled = false;
            if (interview) interview.setSubmitting(false);
            submitText.style.display = 'inline';
            submitLoading.style.display = 'none';
            showError(creativeHire.messages.networkError);
        };

        xhr.send(formData);
    });

    function configureInterview(field) {
        var launch = field.querySelector('[data-interview-launch]');
        var skip = field.querySelector('[data-interview-skip]');
        var embed = field.querySelector('[data-interview-embed]');
        var status = field.querySelector('[data-interview-status]');
        var selected = false;
        var frame, origin, response, requestId, pending, savingRecording;

        function message(text) {
            status.textContent = text || '';
            status.hidden = !text;
        }

        function selectRecorder(next) {
            selected = next;
            savingRecording = false;
            response = null;
            requestId = null;
            message('');
            if (pending) pending.abort();
            pending = null;
            launch.disabled = false;
            if (!selected) close();
            if (skip) skip.hidden = !selected;
            embed.hidden = !selected;
            launch.setAttribute('aria-pressed', String(selected));
        }

        function close() {
            if (frame) frame.remove();
            frame = null;
            launch.hidden = false;
        }

        launch.addEventListener('click', async function () {
            if (frame) return;
            selectRecorder(true);
            launch.disabled = true;
            var controller = new AbortController();
            pending = controller;
            message(creativeHire.messages.openingInterview);
            var data = new FormData();
            data.set('action', 'creativehire_video_interview');
            data.set('job_id', form.getAttribute('data-job-id'));
            data.set('creativehire_nonce', form.elements.creativehire_nonce.value);
            try {
                var result = await fetch(creativeHire.ajaxUrl, { method: 'POST', body: data, signal: controller.signal });
                var payload = await result.json();
                if (pending !== controller) return;
                if (!payload.success) throw new Error(payload.data && payload.data.message);
                var url = new URL(payload.data.url);
                if (url.protocol !== 'https:' && !['localhost', '127.0.0.1'].includes(url.hostname)) throw new Error();
                origin = url.origin;
                frame = document.createElement('iframe');
                frame.title = creativeHire.messages.interviewTitle;
                frame.allow = 'camera; microphone';
                frame.referrerPolicy = 'no-referrer';
                frame.height = '270';
                frame.src = url.href;
                embed.replaceChildren(frame);
                launch.hidden = true;
                frame.focus();
                message('');
            } catch (error) {
                if (pending === controller) message(error.message || creativeHire.messages.interviewUnavailable);
            } finally {
                if (pending === controller) {
                    pending = null;
                    launch.disabled = false;
                }
            }
        });

        if (skip) skip.addEventListener('click', function () { selectRecorder(false); launch.focus(); });
        window.addEventListener('message', function (event) {
            if (!frame || event.source !== frame.contentWindow || event.origin !== origin || !event.data) return;
            var data = event.data;
            if (data.type === 'mellowhire:video-interview-height' && Number.isFinite(data.height)) {
                frame.height = String(Math.min(2000, Math.max(100, Math.ceil(data.height) + 12)));
            }
            if (data.type !== 'mellowhire:video-interview') return;
            if (data.state === 'cleared') {
                selectRecorder(false);
                launch.focus();
                return;
            }
            savingRecording = data.state === 'saving';
            if (data.state === 'ready' && data.response && data.response.mode === 'video'
                && /^[0-9a-f]{64}$/.test(data.response.token) && data.response.revision === field.dataset.revision) {
                response = data.response;
                requestId = null;
                message(creativeHire.messages.recordingReady);
            } else {
                response = null;
                requestId = null;
                if (data.state === 'ready') message(creativeHire.messages.questionsChanged);
                else message('');
            }
        });
        form.addEventListener('input', function () {
            if (!submitBtn.disabled) requestId = null;
        });
        return {
            validate: function () {
                if ((!selected && field.dataset.required !== '1') || response) return true;
                if (savingRecording) {
                    message(creativeHire.messages.savingRecording);
                    return false;
                }
                message(creativeHire.messages.interviewIncomplete);
                (frame || launch).focus();
                return false;
            },
            addResponse: function (data) {
                if (response) data.set('_mh_video_interview', JSON.stringify(response));
                if (!requestId && window.crypto?.getRandomValues) {
                    requestId = Array.from(window.crypto.getRandomValues(new Uint8Array(32)), function (byte) {
                        return byte.toString(16).padStart(2, '0');
                    }).join('');
                }
                if (requestId) data.set('_mh_application_request_id', requestId);
            },
            setSubmitting: function (value) {
                launch.disabled = value;
                if (skip) skip.disabled = value;
                if (frame) frame.inert = value;
            },
            close: close,
        };
    }

    function showError(msg) {
        errorEl.textContent = msg;
        errorEl.style.display = 'block';
        errorEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
})();
