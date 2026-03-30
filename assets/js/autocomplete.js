/**
 * Lightweight Autocomplete for Select Elements
 * Pure Vanilla JavaScript - No dependencies
 * Works offline
 * FIXED: Dropdown appends to body to avoid z-index stacking context issues
 * 
 * Usage: 
 * 1. Auto-init: Add class 'autocomplete' to any <select> element
 * 2. Manual init: initAutocomplete(selectElement) or new AutocompleteSelect(selectElement)
 */

(function() {
    'use strict';
    
    class AutocompleteSelect {
        constructor(selectElement) {
            this.select = selectElement;
            this.options = Array.from(selectElement.options);
            this.isOpen = false;
            this.selectedIndex = -1;
            this.filteredOptions = [...this.options];
            
            this.init();
        }
        
        init() {
            // Скрий оригиналния select
            this.select.style.display = 'none';
            
            // Създай wrapper
            this.wrapper = document.createElement('div');
            this.wrapper.className = 'autocomplete-wrapper';
            this.select.parentNode.insertBefore(this.wrapper, this.select);
            this.wrapper.appendChild(this.select);
            
            // Създай input поле
            this.input = document.createElement('input');
            this.input.type = 'text';
            this.input.className = this.select.className.replace('autocomplete', '').trim();
            this.input.placeholder = this.getPlaceholder();
            this.input.autocomplete = 'off';
            
            // Ако има selected опция, покажи я
            const selectedOption = this.options.find(opt => opt.selected);
            if (selectedOption && selectedOption.value) {
                this.input.value = selectedOption.text;
            }
            
            // Dropdown icon
            this.dropdownIcon = document.createElement('span');
            this.dropdownIcon.className = 'autocomplete-icon';
            this.dropdownIcon.innerHTML = '▼';
            
            // Dropdown menu - APPEND TO BODY!
            this.dropdown = document.createElement('div');
            this.dropdown.className = 'autocomplete-dropdown';
            this.dropdown.style.position = 'fixed'; // Fixed positioning
            this.dropdown.style.zIndex = '10000';
            document.body.appendChild(this.dropdown); // Append to body!
            
            // Input wrapper
            const inputWrapper = document.createElement('div');
            inputWrapper.className = 'autocomplete-input-wrapper';
            inputWrapper.appendChild(this.input);
            inputWrapper.appendChild(this.dropdownIcon);
            
            this.wrapper.appendChild(inputWrapper);
            // Note: dropdown is NOT appended to wrapper, it's in body!
            
            // Event listeners
            this.input.addEventListener('input', () => this.handleInput());
            this.input.addEventListener('focus', () => this.open());
            this.input.addEventListener('keydown', (e) => this.handleKeydown(e));
            this.dropdownIcon.addEventListener('click', () => this.toggle());
            
            // Close on click outside
            document.addEventListener('click', (e) => {
                if (!this.wrapper.contains(e.target) && !this.dropdown.contains(e.target)) {
                    this.close();
                }
            });
            
            // Update position on scroll/resize
            window.addEventListener('scroll', () => this.updatePosition(), true);
            window.addEventListener('resize', () => this.updatePosition());
            
            // Ако select е disabled
            if (this.select.disabled) {
                this.input.disabled = true;
                this.dropdownIcon.style.pointerEvents = 'none';
            }
        }
        
        getPlaceholder() {
            const firstOption = this.options[0];
            if (firstOption && !firstOption.value) {
                return firstOption.text;
            }
            return 'Избери...';
        }
        
        updatePosition() {
            if (!this.isOpen) return;
            
            const rect = this.input.getBoundingClientRect();
            // Position: fixed е спрямо viewport, БЕЗ scrollY!
            this.dropdown.style.top = rect.bottom + 'px';
            this.dropdown.style.left = rect.left + 'px';
            this.dropdown.style.width = rect.width + 'px';
        }
        
        handleInput() {
            const searchTerm = this.input.value.toLowerCase();
            
            // Филтрирай опциите
            this.filteredOptions = this.options.filter(option => {
                if (!option.value) return false; // Skip placeholder
                return option.text.toLowerCase().includes(searchTerm);
            });
            
            this.selectedIndex = -1;
            this.renderDropdown();
            this.open();
        }
        
        handleKeydown(e) {
            if (!this.isOpen && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
                this.open();
                e.preventDefault();
                return;
            }
            
            if (!this.isOpen) return;
            
            switch(e.key) {
                case 'ArrowDown':
                    e.preventDefault();
                    this.selectedIndex = Math.min(this.selectedIndex + 1, this.filteredOptions.length - 1);
                    this.highlightOption();
                    break;
                    
                case 'ArrowUp':
                    e.preventDefault();
                    this.selectedIndex = Math.max(this.selectedIndex - 1, 0);
                    this.highlightOption();
                    break;
                    
                case 'Enter':
                    e.preventDefault();
                    if (this.selectedIndex >= 0) {
                        this.selectOption(this.filteredOptions[this.selectedIndex]);
                    }
                    break;
                    
                case 'Escape':
                    e.preventDefault();
                    this.close();
                    break;
            }
        }
        
        renderDropdown() {
            this.dropdown.innerHTML = '';
            
            if (this.filteredOptions.length === 0) {
                const noResults = document.createElement('div');
                noResults.className = 'autocomplete-option autocomplete-no-results';
                noResults.textContent = 'Няма резултати';
                this.dropdown.appendChild(noResults);
                return;
            }
            
            this.filteredOptions.forEach((option, index) => {
                const div = document.createElement('div');
                div.className = 'autocomplete-option';
                div.textContent = option.text;
                div.dataset.value = option.value;
                div.dataset.index = index;
                
                div.addEventListener('click', () => this.selectOption(option));
                div.addEventListener('mouseenter', () => {
                    this.selectedIndex = index;
                    this.highlightOption();
                });
                
                this.dropdown.appendChild(div);
            });
        }
        
        highlightOption() {
            const options = this.dropdown.querySelectorAll('.autocomplete-option:not(.autocomplete-no-results)');
            options.forEach((opt, idx) => {
                opt.classList.toggle('autocomplete-selected', idx === this.selectedIndex);
            });
            
            // Scroll into view
            if (this.selectedIndex >= 0 && options[this.selectedIndex]) {
                options[this.selectedIndex].scrollIntoView({ block: 'nearest' });
            }
        }
        
        selectOption(option) {
            // Set select value
            this.select.value = option.value;
            
            // Set input text
            this.input.value = option.text;
            
            // Trigger change event on original select
            const event = new Event('change', { bubbles: true });
            this.select.dispatchEvent(event);
            
            this.close();
        }
        
        open() {
            if (this.isOpen) return;
            
            this.isOpen = true;
            this.renderDropdown();
            this.updatePosition(); // Position dropdown
            this.dropdown.classList.add('autocomplete-open');
            this.dropdownIcon.innerHTML = '▲';
        }
        
        close() {
            if (!this.isOpen) return;
            
            this.isOpen = false;
            this.dropdown.classList.remove('autocomplete-open');
            this.dropdownIcon.innerHTML = '▼';
            
            // Ако input е празен или няма съвпадение, reset към selected option
            const currentValue = this.select.value;
            const selectedOption = this.options.find(opt => opt.value === currentValue);
            if (selectedOption) {
                this.input.value = selectedOption.text;
            } else if (!this.input.value) {
                this.input.value = '';
                this.select.value = '';
            }
        }
        
        toggle() {
            if (this.isOpen) {
                this.close();
            } else {
                this.filteredOptions = this.options.filter(opt => opt.value);
                this.open();
            }
        }
        
        destroy() {
            this.select.style.display = '';
            this.wrapper.parentNode.insertBefore(this.select, this.wrapper);
            this.wrapper.remove();
            this.dropdown.remove(); // Remove from body
        }
    }
    
    // ========== IMPROVED INIT FUNCTION ==========
    // Supports both: initAutocomplete() and initAutocomplete(selectElement)
    function initAutocomplete(selectElement) {
        if (selectElement) {
            // Manual init for specific element
            if (selectElement.nodeType === 1 && selectElement.tagName === 'SELECT') {
                if (!selectElement._autocomplete) {
                    selectElement._autocomplete = new AutocompleteSelect(selectElement);
                }
                return selectElement._autocomplete;
            }
        } else {
            // Auto-init for all .autocomplete elements
            const selects = document.querySelectorAll('select.autocomplete');
            const instances = [];
            selects.forEach(select => {
                if (!select._autocomplete) {
                    select._autocomplete = new AutocompleteSelect(select);
                }
                instances.push(select._autocomplete);
            });
            return instances;
        }
    }
    
    // Auto-init on page load
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAutocomplete);
    } else {
        initAutocomplete();
    }
    
    // Expose for manual initialization
    window.AutocompleteSelect = AutocompleteSelect;
    window.initAutocomplete = initAutocomplete;
    
})();
