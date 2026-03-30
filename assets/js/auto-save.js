/* ========================================
   AUTO-SAVE DRAFTS
   Автоматично запазване на форми в localStorage
   ======================================== */

(function() {
    'use strict';
    
    const AUTOSAVE_PREFIX = 'erp_draft_';
    const AUTOSAVE_INTERVAL = 30000; // 30 секунди
    let autosaveIntervals = new Map();
    
    // Initialize auto-save for all forms with data-autosave attribute
    function initAutoSave() {
        const forms = document.querySelectorAll('form[data-autosave]');
        
        forms.forEach(form => {
            const draftKey = form.dataset.autosave;
            if (!draftKey) return;
            
            // Load existing draft
            loadDraft(form, draftKey);
            
            // Setup auto-save
            setupAutoSave(form, draftKey);
            
            // Clear draft on successful submit
            form.addEventListener('submit', function() {
                clearDraft(draftKey);
            });
            
            // Show draft indicator
            showDraftIndicator(form, draftKey);
        });
    }
    
    function setupAutoSave(form, draftKey) {
        // Save on input change
        const inputs = form.querySelectorAll('input, select, textarea');
        inputs.forEach(input => {
            input.addEventListener('input', debounce(() => {
                saveDraft(form, draftKey);
            }, 1000));
        });
        
        // Periodic auto-save
        const intervalId = setInterval(() => {
            saveDraft(form, draftKey);
        }, AUTOSAVE_INTERVAL);
        
        autosaveIntervals.set(draftKey, intervalId);
        
        // Clear interval on page unload
        window.addEventListener('beforeunload', () => {
            clearInterval(intervalId);
        });
    }
    
    function saveDraft(form, draftKey) {
        const formData = new FormData(form);
        const data = {};
        
        for (let [key, value] of formData.entries()) {
            // Skip submit buttons and file inputs
            const input = form.querySelector(`[name="${key}"]`);
            if (input && (input.type === 'submit' || input.type === 'file')) continue;
            
            data[key] = value;
        }
        
        const draft = {
            data: data,
            timestamp: Date.now(),
            url: window.location.href
        };
        
        try {
            localStorage.setItem(AUTOSAVE_PREFIX + draftKey, JSON.stringify(draft));
            updateDraftIndicator(draftKey, true);
            
            // Show subtle notification
            if (window.showToast) {
                // Don't spam toasts, only show occasionally
                const lastToast = parseInt(localStorage.getItem('last_autosave_toast') || 0);
                if (Date.now() - lastToast > 60000) { // Every minute max
                    showToast('Чернова запазена автоматично', 'info');
                    localStorage.setItem('last_autosave_toast', Date.now().toString());
                }
            }
        } catch (e) {
            console.error('Auto-save failed:', e);
        }
    }
    
    function loadDraft(form, draftKey) {
        try {
            const draftJson = localStorage.getItem(AUTOSAVE_PREFIX + draftKey);
            if (!draftJson) return;
            
            const draft = JSON.parse(draftJson);
            
            // Check if draft is too old (more than 7 days)
            const age = Date.now() - draft.timestamp;
            if (age > 7 * 24 * 60 * 60 * 1000) {
                clearDraft(draftKey);
                return;
            }
            
            // Ask user if they want to restore
            const age_hours = Math.floor(age / (60 * 60 * 1000));
            const age_text = age_hours < 1 
                ? 'преди по-малко от час'
                : age_hours === 1 
                    ? 'преди 1 час'
                    : `преди ${age_hours} часа`;
            
            const restore = confirm(
                `Намерена е запазена чернова от ${age_text}.\n\n` +
                `Искате ли да я възстановите?`
            );
            
            if (restore) {
                restoreDraft(form, draft.data);
                if (window.showToast) {
                    showToast('Черновата е възстановена', 'success');
                }
            } else {
                clearDraft(draftKey);
            }
        } catch (e) {
            console.error('Failed to load draft:', e);
        }
    }
    
    function restoreDraft(form, data) {
        for (let [key, value] of Object.entries(data)) {
            const input = form.querySelector(`[name="${key}"]`);
            if (!input) continue;
            
            if (input.type === 'checkbox') {
                input.checked = value === 'on' || value === '1';
            } else if (input.type === 'radio') {
                if (input.value === value) {
                    input.checked = true;
                }
            } else {
                input.value = value;
            }
            
            // Trigger change event for reactive forms
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }
    
    function clearDraft(draftKey) {
        try {
            localStorage.removeItem(AUTOSAVE_PREFIX + draftKey);
            updateDraftIndicator(draftKey, false);
        } catch (e) {
            console.error('Failed to clear draft:', e);
        }
    }
    
    function showDraftIndicator(form, draftKey) {
        // Create draft indicator element
        const indicator = document.createElement('div');
        indicator.id = 'draft-indicator-' + draftKey;
        indicator.className = 'draft-indicator';
        indicator.style.cssText = `
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 8px 12px;
            font-size: 12px;
            color: #6b7280;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            display: none;
            z-index: 1000;
            transition: opacity 0.3s;
        `;
        indicator.innerHTML = `
            <i class="bi bi-check-circle text-success"></i>
            <span>Автоматично запазено</span>
        `;
        
        document.body.appendChild(indicator);
    }
    
    function updateDraftIndicator(draftKey, show) {
        const indicator = document.getElementById('draft-indicator-' + draftKey);
        if (!indicator) return;
        
        if (show) {
            indicator.style.display = 'block';
            indicator.style.opacity = '1';
            
            // Fade out after 3 seconds
            setTimeout(() => {
                indicator.style.opacity = '0';
                setTimeout(() => {
                    indicator.style.display = 'none';
                }, 300);
            }, 3000);
        } else {
            indicator.style.display = 'none';
        }
    }
    
    // Utility: Debounce function
    function debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }
    
    // Global function to manually save draft
    window.saveDraftNow = function(formId) {
        const form = document.getElementById(formId);
        if (!form || !form.dataset.autosave) return;
        saveDraft(form, form.dataset.autosave);
        if (window.showToast) {
            showToast('Черновата е запазена', 'success');
        }
    };
    
    // Global function to clear draft
    window.clearDraftNow = function(formId) {
        const form = document.getElementById(formId);
        if (!form || !form.dataset.autosave) return;
        clearDraft(form.dataset.autosave);
        if (window.showToast) {
            showToast('Черновата е изтрита', 'info');
        }
    };
    
    // Initialize on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAutoSave);
    } else {
        initAutoSave();
    }
})();
