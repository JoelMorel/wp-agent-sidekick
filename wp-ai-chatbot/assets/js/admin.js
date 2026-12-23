/**
 * Agent Sidekick — Admin Settings & Leads Script
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var cfg = window.wpAiChatbotAdmin || {};

        // 1. Section master toggles (show/hide module settings)
        document.querySelectorAll('.wp-ai-module-switch').forEach(function (toggle) {
            toggle.addEventListener('change', function () {
                var targetEl = document.getElementById(this.getAttribute('data-target'));
                var toggleWrap = this.closest('.wp-ai-section-toggle');
                var labelEl = toggleWrap ? toggleWrap.querySelector('.wp-ai-toggle-label') : null;
                if (targetEl) {
                    targetEl.style.display = this.checked ? '' : 'none';
                }
                if (labelEl) {
                    labelEl.textContent = this.checked ? 'Enabled' : 'Disabled';
                }
            });
        });

        // 2. WordPress Media Library picker for Custom Agent Logo
        var uploadLogoBtn = document.getElementById('btn-upload-logo');
        var removeLogoBtn = document.getElementById('btn-remove-logo');
        var logoUrlInput = document.getElementById('bot_logo_url');
        var logoPreview = document.getElementById('wp-ai-logo-preview');
        var defaultStarSvg = '<svg width="20" height="20" viewBox="0 0 24 24" fill="#ffffff"><path d="M12 2L14.4 9.6L22 12L14.4 14.4L12 22L9.6 14.4L2 12L9.6 9.6L12 2Z"/></svg>';
        var mediaFrame;

        if (uploadLogoBtn && typeof wp !== 'undefined' && wp.media) {
            uploadLogoBtn.addEventListener('click', function (e) {
                e.preventDefault();
                if (mediaFrame) {
                    mediaFrame.open();
                    return;
                }
                mediaFrame = wp.media({
                    title: 'Select or Upload Agent Logo',
                    button: { text: 'Use as Agent Logo' },
                    library: { type: 'image' },
                    multiple: false
                });
                mediaFrame.on('select', function () {
                    var attachment = mediaFrame.state().get('selection').first().toJSON();
                    if (attachment && attachment.url) {
                        logoUrlInput.value = attachment.url;
                        var img = document.createElement('img');
                        img.src = attachment.url;
                        img.alt = '';
                        img.style.width = '100%';
                        img.style.height = '100%';
                        img.style.objectFit = 'cover';
                        logoPreview.innerHTML = '';
                        logoPreview.appendChild(img);
                        if (removeLogoBtn) removeLogoBtn.style.display = '';
                    }
                });
                mediaFrame.open();
            });
        }

        if (removeLogoBtn && logoUrlInput && logoPreview) {
            removeLogoBtn.addEventListener('click', function () {
                logoUrlInput.value = '';
                logoPreview.innerHTML = defaultStarSvg;
                removeLogoBtn.style.display = 'none';
            });
        }

        // 3. Provider switcher
        var providerSelect = document.getElementById('wp_ai_provider');
        if (providerSelect) {
            providerSelect.addEventListener('change', function () {
                document.querySelectorAll('.provider-fields').forEach(function (row) {
                    row.style.display = 'none';
                });
                var selected = providerSelect.value;
                document.querySelectorAll('.provider-' + selected).forEach(function (row) {
                    row.style.display = '';
                });
            });
        }

        // 4. Handoff channel switcher
        var handoffChannelSelect = document.getElementById('handoff_channel');
        var handoffTargetRow = document.getElementById('row-handoff-target');
        var handoffTargetInput = document.getElementById('handoff_target');
        var handoffTargetDesc = document.getElementById('desc-handoff-target');

        function updateHandoffFields() {
            if (!handoffChannelSelect || !handoffTargetRow || !handoffTargetInput || !handoffTargetDesc) {
                return;
            }
            var channel = handoffChannelSelect.value;
            if (channel === 'email') {
                handoffTargetRow.style.display = 'none';
            } else {
                handoffTargetRow.style.display = '';
                if (channel === 'calendly') {
                    handoffTargetInput.placeholder = 'https://calendly.com/your-agency/15min';
                    handoffTargetDesc.textContent = 'Paste your Calendly, Cal.com, or TidyCal booking URL.';
                } else if (channel === 'telegram') {
                    handoffTargetInput.placeholder = 'yourusername (or https://t.me/yourusername)';
                    handoffTargetDesc.textContent = 'Enter your Telegram username or link.';
                } else if (channel === 'whatsapp') {
                    handoffTargetInput.placeholder = '+1234567890';
                    handoffTargetDesc.textContent = 'Enter your WhatsApp phone number with country code.';
                } else if (channel === 'sms') {
                    handoffTargetInput.placeholder = '+1234567890';
                    handoffTargetDesc.textContent = 'Enter your mobile phone number for direct SMS.';
                } else if (channel === 'phone') {
                    handoffTargetInput.placeholder = '+1234567890';
                    handoffTargetDesc.textContent = 'Enter your phone number for click-to-call.';
                } else if (channel === 'custom') {
                    handoffTargetInput.placeholder = 'https://support.yourcompany.com or Gorgias/Help Scout URL';
                    handoffTargetDesc.textContent = 'Paste your external helpdesk or support page link.';
                }
            }
        }

        if (handoffChannelSelect) {
            handoffChannelSelect.addEventListener('change', updateHandoffFields);
            updateHandoffFields();
        }

        // 5. Toggle visibility for password fields
        document.querySelectorAll('.toggle-visibility').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var targetId = this.getAttribute('data-target');
                var input = document.getElementById(targetId);
                if (input) {
                    input.type = (input.type === 'password') ? 'text' : 'password';
                }
            });
        });

        // 6. Test connection AJAX
        var testBtn = document.getElementById('btn-test-connection');
        var statusEl = document.getElementById('test-connection-status');
        if (testBtn && statusEl && cfg.testConnectionUrl) {
            testBtn.addEventListener('click', function () {
                statusEl.textContent = 'Testing connection...';
                statusEl.style.color = '#555';
                testBtn.disabled = true;

                fetch(cfg.testConnectionUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': cfg.nonce || ''
                    }
                })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    testBtn.disabled = false;
                    if (data.success) {
                        statusEl.textContent = '✓ ' + (data.reply || 'Success! Connection established.');
                        statusEl.style.color = '#46b450';
                    } else {
                        statusEl.textContent = '✗ ' + (data.message || 'Connection failed.');
                        statusEl.style.color = '#dc3232';
                    }
                })
                .catch(function (err) {
                    testBtn.disabled = false;
                    statusEl.textContent = '✗ Network error: ' + err.message;
                    statusEl.style.color = '#dc3232';
                });
            });
        }

        // 7. Auto-Scan My Site AJAX
        var scanBtn = document.getElementById('btn-scan-site');
        var scanStatusEl = document.getElementById('scan-site-status');
        var kbTextarea = document.getElementById('knowledge_base');
        if (scanBtn && scanStatusEl && kbTextarea && cfg.scanSiteUrl) {
            scanBtn.addEventListener('click', function () {
                if (kbTextarea.value.trim().length > 0 && !confirm('Replace the current Business Info & FAQs with an AI-generated summary of your website? (You can still review and edit before saving.)')) {
                    return;
                }
                scanBtn.disabled = true;
                scanStatusEl.textContent = 'Scanning your pages and generating brief...';
                scanStatusEl.style.color = '#555';

                fetch(cfg.scanSiteUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': cfg.nonce || ''
                    }
                })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    scanBtn.disabled = false;
                    if (data.success && data.brief) {
                        kbTextarea.value = data.brief;
                        scanStatusEl.textContent = '✓ Scanned ' + (data.pages_scanned || 0) + ' pages! Review below and click Save Settings.';
                        scanStatusEl.style.color = '#46b450';
                    } else {
                        scanStatusEl.textContent = '✗ ' + (data.message || 'Scan failed. Make sure your API key is saved first.');
                        scanStatusEl.style.color = '#dc3232';
                    }
                })
                .catch(function (err) {
                    scanBtn.disabled = false;
                    scanStatusEl.textContent = '✗ Network error: ' + err.message;
                    scanStatusEl.style.color = '#dc3232';
                });
            });
        }

        // 8. Clear Leads AJAX (Settings page + standalone Leads page)
        ['btn-clear-leads', 'btn-clear-leads-standalone'].forEach(function (btnId) {
            var btn = document.getElementById(btnId);
            if (btn && cfg.clearLeadsUrl) {
                btn.addEventListener('click', function () {
                    if (confirm('Are you sure you want to clear all captured leads?')) {
                        fetch(cfg.clearLeadsUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-WP-Nonce': cfg.nonce || ''
                            }
                        })
                        .then(function () {
                            window.location.reload();
                        });
                    }
                });
            }
        });
    });
})();
