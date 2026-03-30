/* ========================================
   DRAG & DROP FILE UPLOAD
   Drag & drop файлове навсякъде
   ======================================== */

(function() {
    'use strict';
    
    function initDragDrop() {
        // Find all file inputs and add drag & drop
        const fileInputs = document.querySelectorAll('input[type="file"]');
        
        fileInputs.forEach(input => {
            if (input.dataset.dragdrop === 'false') return; // Skip if disabled
            
            makeDragDroppable(input);
        });
        
        // Global drag & drop zone (optional)
        setupGlobalDragDrop();
    }
    
    function makeDragDroppable(input) {
        // Create wrapper if not exists
        let wrapper = input.closest('.drag-drop-wrapper');
        
        if (!wrapper) {
            wrapper = document.createElement('div');
            wrapper.className = 'drag-drop-wrapper';
            input.parentNode.insertBefore(wrapper, input);
            wrapper.appendChild(input);
        }
        
        // Add visual indicator
        const indicator = document.createElement('div');
        indicator.className = 'drag-drop-indicator';
        indicator.innerHTML = `
            <div class="drag-drop-content">
                <i class="bi bi-cloud-upload" style="font-size: 48px; color: var(--amber);"></i>
                <div class="mt-3">
                    <strong>Пуснете файловете тук</strong><br>
                    <small class="text-muted">или кликнете за избор</small>
                </div>
            </div>
        `;
        indicator.style.cssText = `
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(245, 158, 11, 0.05);
            border: 2px dashed var(--amber);
            border-radius: 8px;
            display: none;
            align-items: center;
            justify-content: center;
            text-align: center;
            pointer-events: none;
            z-index: 10;
        `;
        wrapper.appendChild(indicator);
        
        // Style wrapper
        wrapper.style.position = 'relative';
        wrapper.style.minHeight = '120px';
        
        // Drag events
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            wrapper.addEventListener(eventName, preventDefaults, false);
        });
        
        function preventDefaults(e) {
            e.preventDefault();
            e.stopPropagation();
        }
        
        ['dragenter', 'dragover'].forEach(eventName => {
            wrapper.addEventListener(eventName, () => {
                wrapper.classList.add('drag-active');
                indicator.style.display = 'flex';
            }, false);
        });
        
        ['dragleave', 'drop'].forEach(eventName => {
            wrapper.addEventListener(eventName, () => {
                wrapper.classList.remove('drag-active');
                indicator.style.display = 'none';
            }, false);
        });
        
        wrapper.addEventListener('drop', (e) => {
            const files = e.dataTransfer.files;
            handleFiles(files, input);
        }, false);
        
        // Click to select
        wrapper.addEventListener('click', (e) => {
            if (e.target === input) return; // Already clicked input
            input.click();
        });
        
        // Handle file selection
        input.addEventListener('change', (e) => {
            handleFiles(e.target.files, input);
        });
    }
    
    function handleFiles(files, input) {
        if (!files || files.length === 0) return;
        
        // Check file type restrictions
        const accept = input.accept;
        if (accept) {
            const acceptedTypes = accept.split(',').map(t => t.trim());
            const invalidFiles = Array.from(files).filter(file => {
                return !acceptedTypes.some(type => {
                    if (type.startsWith('.')) {
                        return file.name.toLowerCase().endsWith(type.toLowerCase());
                    } else {
                        return file.type.match(new RegExp(type.replace('*', '.*')));
                    }
                });
            });
            
            if (invalidFiles.length > 0) {
                if (window.showToast) {
                    showToast(
                        `Невалиден тип файл: ${invalidFiles[0].name}. Позволени: ${accept}`,
                        'error'
                    );
                } else {
                    alert(`Невалиден тип файл: ${invalidFiles[0].name}`);
                }
                return;
            }
        }
        
        // Check file size (default 10MB per file)
        const maxSize = parseInt(input.dataset.maxSize) || (10 * 1024 * 1024);
        const oversizedFiles = Array.from(files).filter(file => file.size > maxSize);
        
        if (oversizedFiles.length > 0) {
            const sizeMB = (oversizedFiles[0].size / (1024 * 1024)).toFixed(2);
            const maxSizeMB = (maxSize / (1024 * 1024)).toFixed(0);
            if (window.showToast) {
                showToast(
                    `Файлът ${oversizedFiles[0].name} е твърде голям (${sizeMB}MB). Максимум: ${maxSizeMB}MB`,
                    'error'
                );
            } else {
                alert(`Файлът е твърде голям. Максимум: ${maxSizeMB}MB`);
            }
            return;
        }
        
        // Show file preview
        showFilePreview(files, input);
        
        // Trigger custom event
        const event = new CustomEvent('files-selected', { detail: { files: files } });
        input.dispatchEvent(event);
        
        if (window.showToast) {
            const count = files.length;
            showToast(
                `${count} ${count === 1 ? 'файл' : 'файла'} избран${count === 1 ? '' : 'и'}`,
                'success'
            );
        }
    }
    
    function showFilePreview(files, input) {
        const wrapper = input.closest('.drag-drop-wrapper');
        if (!wrapper) return;
        
        // Remove old preview
        const oldPreview = wrapper.querySelector('.file-preview');
        if (oldPreview) oldPreview.remove();
        
        // Create new preview
        const preview = document.createElement('div');
        preview.className = 'file-preview mt-2';
        
        let html = '<div class="list-group list-group-flush">';
        
        Array.from(files).forEach((file, index) => {
            const size = formatFileSize(file.size);
            const icon = getFileIcon(file.type);
            
            html += `
                <div class="list-group-item d-flex align-items-center py-2">
                    <i class="bi ${icon} me-2 text-primary" style="font-size: 24px;"></i>
                    <div class="flex-grow-1">
                        <div class="small"><strong>${escapeHtml(file.name)}</strong></div>
                        <div class="text-muted" style="font-size: 11px;">${size}</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-danger" 
                            onclick="removeFile(this, ${index})" title="Премахни">
                        <i class="bi bi-x"></i>
                    </button>
                </div>
            `;
        });
        
        html += '</div>';
        preview.innerHTML = html;
        
        wrapper.appendChild(preview);
    }
    
    function formatFileSize(bytes) {
        if (bytes === 0) return '0 Bytes';
        const k = 1024;
        const sizes = ['Bytes', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return Math.round((bytes / Math.pow(k, i)) * 100) / 100 + ' ' + sizes[i];
    }
    
    function getFileIcon(mimeType) {
        if (mimeType.startsWith('image/')) return 'bi-file-earmark-image';
        if (mimeType.startsWith('video/')) return 'bi-file-earmark-play';
        if (mimeType.startsWith('audio/')) return 'bi-file-earmark-music';
        if (mimeType.includes('pdf')) return 'bi-file-earmark-pdf';
        if (mimeType.includes('word') || mimeType.includes('document')) return 'bi-file-earmark-word';
        if (mimeType.includes('excel') || mimeType.includes('spreadsheet')) return 'bi-file-earmark-excel';
        if (mimeType.includes('powerpoint') || mimeType.includes('presentation')) return 'bi-file-earmark-ppt';
        if (mimeType.includes('zip') || mimeType.includes('compressed')) return 'bi-file-earmark-zip';
        return 'bi-file-earmark';
    }
    
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    function setupGlobalDragDrop() {
        // Prevent default drag behavior on whole document
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            document.addEventListener(eventName, (e) => {
                // Only prevent if not on a file input wrapper
                if (!e.target.closest('.drag-drop-wrapper')) {
                    e.preventDefault();
                    e.stopPropagation();
                }
            }, false);
        });
    }
    
    // Global function to remove file from preview
    window.removeFile = function(button, index) {
        const preview = button.closest('.file-preview');
        const wrapper = preview?.closest('.drag-drop-wrapper');
        const input = wrapper?.querySelector('input[type="file"]');
        
        if (!input) return;
        
        // Clear the input (can't remove individual files from FileList)
        input.value = '';
        
        // Remove preview
        if (preview) preview.remove();
        
        if (window.showToast) {
            showToast('Файлът е премахнат', 'info');
        }
    };
    
    // Initialize on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initDragDrop);
    } else {
        initDragDrop();
    }
    
    // Re-initialize when new inputs are added dynamically
    window.initDragDropForElement = function(element) {
        const fileInputs = element.querySelectorAll('input[type="file"]');
        fileInputs.forEach(input => {
            if (input.dataset.dragdrop === 'false') return;
            makeDragDroppable(input);
        });
    };
})();
