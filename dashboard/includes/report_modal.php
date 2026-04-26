<!-- Report Modal Component -->
<!-- Include on any page that has report triggers. Requires report_handler.php as backend. -->
<div class="ss-report-overlay" id="ssReportOverlay" style="display:none;">
    <div class="ss-report-dialog">
        <div class="ss-report-header">
            <h3 style="margin:0;font-size:18px;color:var(--text-primary);">Report Content</h3>
            <button type="button" class="ss-report-close" onclick="closeReportModal()">&times;</button>
        </div>
        <form method="POST" action="report_handler.php" id="ssReportForm">
            <input type="hidden" name="content_type" id="ssReportContentType" value="">
            <input type="hidden" name="content_id" id="ssReportContentId" value="">
            <input type="hidden" name="community_id" id="ssReportCommunityId" value="0">
            <input type="hidden" name="return_url" id="ssReportReturnUrl" value="">

            <p style="margin: 0 0 14px; color: var(--text-secondary); font-size: 14px;">Why are you reporting this? Select a reason below.</p>

            <div class="ss-report-options">
                <label class="ss-report-option">
                    <input type="radio" name="category" value="spam_misleading" required>
                    <span class="ss-report-option-text">
                        <strong>Spam or Misleading</strong>
                        <small>Irrelevant, repetitive, or deceptive content</small>
                    </span>
                </label>
                <label class="ss-report-option">
                    <input type="radio" name="category" value="hate_harassment">
                    <span class="ss-report-option-text">
                        <strong>Hate Speech or Harassment</strong>
                        <small>Targeting individuals or groups</small>
                    </span>
                </label>
                <label class="ss-report-option">
                    <input type="radio" name="category" value="misinformation">
                    <span class="ss-report-option-text">
                        <strong>Misinformation</strong>
                        <small>False or misleading health/safety claims</small>
                    </span>
                </label>
                <label class="ss-report-option">
                    <input type="radio" name="category" value="self_harm">
                    <span class="ss-report-option-text">
                        <strong>Self-Harm or Suicide</strong>
                        <small>Content promoting or describing self-harm</small>
                    </span>
                </label>
                <label class="ss-report-option">
                    <input type="radio" name="category" value="sexual_inappropriate">
                    <span class="ss-report-option-text">
                        <strong>Sexual or Inappropriate</strong>
                        <small>Sexually explicit or age-inappropriate content</small>
                    </span>
                </label>
                <label class="ss-report-option">
                    <input type="radio" name="category" value="violent_abusive">
                    <span class="ss-report-option-text">
                        <strong>Violent or Abusive</strong>
                        <small>Threats, graphic violence, or abuse</small>
                    </span>
                </label>
                <label class="ss-report-option">
                    <input type="radio" name="category" value="privacy_violation">
                    <span class="ss-report-option-text">
                        <strong>Privacy Violation</strong>
                        <small>Sharing personal information without consent</small>
                    </span>
                </label>
                <label class="ss-report-option">
                    <input type="radio" name="category" value="other">
                    <span class="ss-report-option-text">
                        <strong>Other</strong>
                        <small>Something else not listed above</small>
                    </span>
                </label>
            </div>

            <div class="ss-report-other-box" id="ssReportOtherBox" style="display:none;">
                <label style="font-weight:700;font-size:13px;color:var(--text-primary);display:block;margin-bottom:6px;">Please explain (required for "Other")</label>
                <textarea name="other_explanation" id="ssReportOtherText" placeholder="Describe the issue..." style="width:100%;min-height:70px;padding:10px 12px;border:1px solid var(--border-soft);border-radius:10px;font-family:inherit;font-size:13px;resize:vertical;background:var(--bg-soft);color:var(--text-primary);"></textarea>
            </div>

            <div style="margin-top:12px;">
                <label style="font-weight:700;font-size:13px;color:var(--text-primary);display:block;margin-bottom:6px;">Additional context (optional)</label>
                <textarea name="additional_context" placeholder="Anything else you'd like us to know..." style="width:100%;min-height:60px;padding:10px 12px;border:1px solid var(--border-soft);border-radius:10px;font-family:inherit;font-size:13px;resize:vertical;background:var(--bg-soft);color:var(--text-primary);"></textarea>
            </div>

            <div class="ss-report-actions">
                <button type="button" class="ss-report-cancel" onclick="closeReportModal()">Cancel</button>
                <button type="submit" class="ss-report-submit">Submit Report</button>
            </div>
        </form>
    </div>
</div>

<style>
.ss-report-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.60);
    backdrop-filter: none;
    z-index: 10000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}
.ss-report-dialog {
    background: var(--bg-card);
    border-radius: 20px;
    box-shadow: var(--shadow-lg);
    width: 100%;
    max-width: 520px;
    max-height: 85vh;
    overflow-y: auto;
    padding: 24px;
    border: 1px solid var(--border-soft);
}
.ss-report-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 16px;
}
.ss-report-close {
    background: none;
    border: none;
    font-size: 24px;
    cursor: pointer;
    color: var(--text-muted);
    padding: 4px 8px;
    line-height: 1;
}
.ss-report-close:hover { color: var(--text-primary); }

.ss-report-options {
    display: flex;
    flex-direction: column;
    gap: 6px;
    margin-bottom: 14px;
}
.ss-report-option {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 12px 14px;
    border: 1px solid var(--border-soft);
    border-radius: 12px;
    cursor: pointer;
    transition: background 0.12s, border-color 0.12s;
}
.ss-report-option:hover {
    background: rgba(16, 27, 21, 0.62);
}
.ss-report-option:has(input:checked) {
    background: rgba(57, 255, 20, 0.10);
    border-color: rgba(57, 255, 20, 0.28);
}
.ss-report-option input[type="radio"] {
    margin-top: 3px;
    accent-color: var(--accent-primary);
    flex-shrink: 0;
}
.ss-report-option-text {
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.ss-report-option-text strong {
    font-size: 13.5px;
    color: var(--text-primary);
}
.ss-report-option-text small {
    font-size: 12px;
    color: var(--text-muted);
}

.ss-report-actions {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
    margin-top: 18px;
}
.ss-report-cancel {
    background: var(--bg-soft);
    border: 1px solid var(--border-soft);
    color: var(--text-primary);
    font-weight: 700;
    font-size: 14px;
    padding: 10px 20px;
    border-radius: 10px;
    cursor: pointer;
    transition: background 0.12s;
}
.ss-report-cancel:hover { background: rgba(57, 255, 20, 0.10); }
.ss-report-submit {
    background: linear-gradient(180deg, rgba(57, 255, 20, 0.20), rgba(16, 27, 21, 0.92));
    color: var(--text-primary);
    border: 1px solid rgba(57, 255, 20, 0.28);
    font-weight: 700;
    font-size: 14px;
    padding: 10px 24px;
    border-radius: 10px;
    cursor: pointer;
    transition: transform 0.12s ease, box-shadow 0.12s ease;
    box-shadow: var(--shadow-sm);
}
.ss-report-submit:hover { transform: translateY(-1px); box-shadow: var(--shadow-md); }
</style>

<script>
function openReportModal(contentType, contentId, communityId) {
    const overlay = document.getElementById('ssReportOverlay');
    document.getElementById('ssReportContentType').value = contentType || '';
    document.getElementById('ssReportContentId').value = contentId || '';
    document.getElementById('ssReportCommunityId').value = communityId || '0';
    document.getElementById('ssReportReturnUrl').value = window.location.pathname + window.location.search;
    // Reset form
    document.getElementById('ssReportForm').reset();
    document.getElementById('ssReportOtherBox').style.display = 'none';
    overlay.style.display = 'flex';
}

function closeReportModal() {
    document.getElementById('ssReportOverlay').style.display = 'none';
}

// Show/hide "Other" explanation box
document.querySelectorAll('#ssReportForm input[name="category"]').forEach(radio => {
    radio.addEventListener('change', () => {
        const otherBox = document.getElementById('ssReportOtherBox');
        otherBox.style.display = radio.value === 'other' && radio.checked ? 'block' : 'none';
        const otherText = document.getElementById('ssReportOtherText');
        if (radio.value === 'other') {
            otherText.required = true;
        } else {
            otherText.required = false;
        }
    });
});

// Close report modal on overlay click
document.getElementById('ssReportOverlay')?.addEventListener('click', function(e) {
    if (e.target === this) closeReportModal();
});
</script>
