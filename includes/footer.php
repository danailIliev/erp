    </main>
</div>

<!-- Bootstrap JS -->
<script src="<?= BASE_URL ?>/assets/js/bootstrap.bundle.min.js"></script>

<!-- Autocomplete JS -->
<script src="<?= BASE_URL ?>/assets/js/autocomplete.js"></script>

<!-- Advanced Features -->
<script src="<?= BASE_URL ?>/assets/js/auto-save.js"></script>
<script src="<?= BASE_URL ?>/assets/js/advanced-search.js"></script>
<script src="<?= BASE_URL ?>/assets/js/drag-drop.js"></script>

<!-- Toast Container -->
<div id="toastContainer" style="position: fixed; top: 20px; right: 20px; z-index: 9999;"></div>

<!-- Mobile Menu Toggle -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const mobileMenuBtn = document.getElementById('mobileMenuBtn');
    const sidebar = document.querySelector('.sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    
    if (mobileMenuBtn) {
        // Отваряне на меню
        mobileMenuBtn.addEventListener('click', function() {
            sidebar.classList.add('active');
            overlay.classList.add('active');
        });
        
        // Затваряне на меню при клик на overlay
        overlay.addEventListener('click', function() {
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
        });
        
        // Затваряне на меню при клик на линк
        const navLinks = sidebar.querySelectorAll('.nav-item');
        navLinks.forEach(link => {
            link.addEventListener('click', function() {
                sidebar.classList.remove('active');
                overlay.classList.remove('active');
            });
        });
    }
});
</script>

<!-- Dark Mode -->
<script>
(function() {
    const darkModeToggle = document.getElementById('darkModeToggle');
    if (!darkModeToggle) return;
    
    // Load saved preference
    const darkMode = localStorage.getItem('darkMode') === 'true';
    if (darkMode) {
        enableDarkMode(false);
    }
    
    // Toggle dark mode
    darkModeToggle.addEventListener('click', function() {
        const isActive = document.body.classList.contains('dark-mode');
        if (isActive) {
            disableDarkMode();
        } else {
            enableDarkMode(true);
        }
    });
    
    function enableDarkMode(animate = true) {
        if (animate) {
            document.body.classList.add('dark-mode-transition');
            setTimeout(() => {
                document.body.classList.remove('dark-mode-transition');
            }, 300);
        }
        
        document.body.classList.add('dark-mode');
        darkModeToggle.classList.add('active');
        localStorage.setItem('darkMode', 'true');
    }
    
    function disableDarkMode() {
        document.body.classList.add('dark-mode-transition');
        setTimeout(() => {
            document.body.classList.remove('dark-mode-transition');
        }, 300);
        
        document.body.classList.remove('dark-mode');
        darkModeToggle.classList.remove('active');
        localStorage.setItem('darkMode', 'false');
    }
    
    // Keyboard shortcut: Shift+D
    document.addEventListener('keydown', function(e) {
        if (e.shiftKey && e.key === 'D') {
            darkModeToggle.click();
        }
    });
})();
</script>

<!-- Global Utilities & Shortcuts -->
<script>
// ========== TOAST NOTIFICATIONS ==========
window.showToast = function(message, type = 'info') {
    const container = document.getElementById('toastContainer');
    if (!container) return;
    
    const icons = {
        success: '<i class="bi bi-check-circle-fill"></i>',
        error: '<i class="bi bi-exclamation-circle-fill"></i>',
        warning: '<i class="bi bi-exclamation-triangle-fill"></i>',
        info: '<i class="bi bi-info-circle-fill"></i>'
    };
    
    const colors = {
        success: '#10b981',
        error: '#ef4444',
        warning: '#f59e0b',
        info: '#3b82f6'
    };
    
    const toastId = 'toast-' + Date.now();
    const toast = document.createElement('div');
    toast.id = toastId;
    toast.className = 'toast-item';
    toast.style.cssText = `
        background: white;
        border-left: 4px solid ${colors[type]};
        padding: 16px 20px;
        margin-bottom: 12px;
        border-radius: 8px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 300px;
        animation: slideIn 0.3s ease-out;
        cursor: pointer;
    `;
    
    toast.innerHTML = `
        <div style="color: ${colors[type]}; font-size: 20px; line-height: 1;">
            ${icons[type]}
        </div>
        <div style="flex: 1; font-size: 14px; color: #333;">
            ${message}
        </div>
        <div style="color: #999; font-size: 20px; line-height: 1;">
            <i class="bi bi-x"></i>
        </div>
    `;
    
    // Click to dismiss
    toast.addEventListener('click', () => {
        toast.style.animation = 'slideOut 0.3s ease-out';
        setTimeout(() => toast.remove(), 300);
    });
    
    container.appendChild(toast);
    
    // Auto dismiss after 4 seconds
    setTimeout(() => {
        if (document.getElementById(toastId)) {
            toast.style.animation = 'slideOut 0.3s ease-out';
            setTimeout(() => toast.remove(), 300);
        }
    }, 4000);
};

// ========== KEYBOARD SHORTCUTS ==========
document.addEventListener('keydown', function(e) {
    // Ctrl+S - Save (prevent browser save)
    if (e.ctrlKey && e.key === 's') {
        e.preventDefault();
        const submitBtn = document.querySelector('button[type="submit"]');
        if (submitBtn && !submitBtn.disabled) {
            submitBtn.click();
            showToast('Запазване... (Ctrl+S)', 'info');
        }
    }
    
    // Ctrl+N - New (if there's an "Add" button)
    if (e.ctrlKey && e.key === 'n') {
        e.preventDefault();
        const addBtn = document.querySelector('[data-bs-target*="modalAdd"], .btn-add, #addBtn');
        if (addBtn) {
            addBtn.click();
        }
    }
    
    // / - Focus search (like GitHub)
    if (e.key === '/' && !['INPUT', 'TEXTAREA'].includes(e.target.tagName)) {
        e.preventDefault();
        const searchInput = document.querySelector('input[type="search"], input[name="search"], #searchInput');
        if (searchInput) {
            searchInput.focus();
            searchInput.select();
        }
    }
    
    // Esc - Close modals
    if (e.key === 'Escape') {
        const openModal = document.querySelector('.modal.show');
        if (openModal) {
            const bsModal = bootstrap.Modal.getInstance(openModal);
            if (bsModal) bsModal.hide();
        }
    }
    
    // Ctrl+K - Quick search (optional, for future)
    if (e.ctrlKey && e.key === 'k') {
        e.preventDefault();
        // Open advanced search modal
        if (typeof openAdvancedSearch === 'function') {
            openAdvancedSearch();
        } else {
            // Fallback to regular search
            const searchInput = document.querySelector('input[type="search"], input[name="search"]');
            if (searchInput) {
                searchInput.focus();
                searchInput.select();
            }
        }
    }
});

// ========== SMOOTH ANIMATIONS ==========
// Fade-in on page load
document.addEventListener('DOMContentLoaded', function() {
    // Add fade-in to cards
    const cards = document.querySelectorAll('.card');
    cards.forEach((card, index) => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'opacity 0.3s ease-out, transform 0.3s ease-out';
        
        setTimeout(() => {
            card.style.opacity = '1';
            card.style.transform = 'translateY(0)';
        }, index * 50); // Stagger animation
    });
    
    // Smooth scroll for all anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
            const href = this.getAttribute('href');
            if (href !== '#' && href !== '#!') {
                e.preventDefault();
                const target = document.querySelector(href);
                if (target) {
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
        });
    });
});

// ========== AUTO-CONVERT FLASH MESSAGES TO TOASTS ==========
document.addEventListener('DOMContentLoaded', function() {
    // Convert Bootstrap alerts to toasts
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        let type = 'info';
        if (alert.classList.contains('alert-success')) type = 'success';
        if (alert.classList.contains('alert-danger')) type = 'error';
        if (alert.classList.contains('alert-warning')) type = 'warning';
        
        const message = alert.textContent.trim();
        if (message) {
            showToast(message, type);
            alert.remove(); // Remove the alert from DOM
        }
    });
});
</script>

<!-- Animation Keyframes -->
<style>
@keyframes slideIn {
    from {
        transform: translateX(400px);
        opacity: 0;
    }
    to {
        transform: translateX(0);
        opacity: 1;
    }
}

@keyframes slideOut {
    from {
        transform: translateX(0);
        opacity: 1;
    }
    to {
        transform: translateX(400px);
        opacity: 0;
    }
}

/* Smooth transitions for all interactive elements */
button, .btn, a, input, select, textarea {
    transition: all 0.2s ease;
}

/* Focus states */
input:focus, select:focus, textarea:focus {
    border-color: var(--amber) !important;
    box-shadow: 0 0 0 0.2rem rgba(245, 158, 11, 0.25) !important;
}

/* Button hover effects */
.btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.15);
}

.btn:active {
    transform: translateY(0);
}

/* Loading spinner */
.btn.loading {
    pointer-events: none;
    position: relative;
}

.btn.loading::after {
    content: '';
    position: absolute;
    width: 16px;
    height: 16px;
    top: 50%;
    left: 50%;
    margin-left: -8px;
    margin-top: -8px;
    border: 2px solid transparent;
    border-top-color: currentColor;
    border-radius: 50%;
    animation: spin 0.6s linear infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

/* Table row hover */
.table tbody tr {
    transition: background-color 0.2s ease;
}

.table tbody tr:hover {
    background-color: rgba(245, 158, 11, 0.05);
}

/* Modal animations */
.modal.fade .modal-dialog {
    transition: transform 0.3s ease-out;
}

.modal.show .modal-dialog {
    transform: none;
}

/* Card hover effect */
.card {
    transition: box-shadow 0.3s ease, transform 0.3s ease;
}

.card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

/* Pulse animation for notifications */
@keyframes pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.7; }
}
</style>

</body>
</html>
