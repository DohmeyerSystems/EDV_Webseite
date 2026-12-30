/**
 * Custom Modal System - Stylische Pop-Ups für Dohmeyer Systems
 * Ersetzt alert(), confirm() und prompt() durch schöne Modals
 */

/** Text für innerHTML: Meldungen, Titel und Vorgaben kommen oft aus Nutzer- oder Serverdaten und dürfen kein HTML werden */
function customModalEscape(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
}

/** Meldung als Absatz; Zeilenumbrüche bleiben sichtbar */
function customModalMessage(message) {
    return `<p class="custom-modal-message">${customModalEscape(message).replace(/\n/g, '<br>')}</p>`;
}

class CustomModal {
    constructor() {
        this.modalContainer = null;
        this.createModalContainer();
    }

    createModalContainer() {
        if (document.getElementById('custom-modal-container')) return;

        const container = document.createElement('div');
        container.id = 'custom-modal-container';
        document.body.appendChild(container);
        this.modalContainer = container;
    }

    /**
     * Alert Modal - Ersetzt window.alert()
     */
    alert(message, title = 'Hinweis') {
        return new Promise((resolve) => {
            const modal = this.createModal(title, customModalMessage(message), [
                {
                    text: 'OK',
                    style: 'primary',
                    onClick: () => {
                        this.closeModal();
                        resolve(true);
                    }
                }
            ]);
            this.showModal(modal);
        });
    }

    /**
     * Confirm Modal - Ersetzt window.confirm()
     */
    confirm(message, title = 'Bestätigung', options = {}) {
        const confirmText = options.confirmText || 'OK';
        const cancelText = options.cancelText || 'Abbrechen';

        return new Promise((resolve) => {
            const modal = this.createModal(title, customModalMessage(message), [
                {
                    text: cancelText,
                    style: 'secondary',
                    onClick: () => {
                        this.closeModal();
                        resolve(false);
                    }
                },
                {
                    text: confirmText,
                    style: 'primary',
                    onClick: () => {
                        this.closeModal();
                        resolve(true);
                    }
                }
            ]);
            this.showModal(modal);
        });
    }

    /**
     * Prompt Modal - Ersetzt window.prompt()
     */
    prompt(message, title = 'Eingabe', defaultValue = '', options = {}) {
        const confirmText = options.confirmText || 'OK';
        const cancelText = options.cancelText || 'Abbrechen';
        const placeholder = options.placeholder || '';
        const required = options.required !== false;
        const type = options.type || 'text';

        return new Promise((resolve) => {
            let inputValue = defaultValue;

            const inputHtml = type === 'textarea'
                ? `<textarea id="custom-modal-input" class="custom-modal-input" placeholder="${customModalEscape(placeholder)}" rows="4">${customModalEscape(defaultValue)}</textarea>`
                : `<input type="${customModalEscape(type)}" id="custom-modal-input" class="custom-modal-input" placeholder="${customModalEscape(placeholder)}" value="${customModalEscape(defaultValue)}">`;

            const content = `
                ${customModalMessage(message)}
                ${inputHtml}
            `;

            const modal = this.createModal(title, content, [
                {
                    text: cancelText,
                    style: 'secondary',
                    onClick: () => {
                        this.closeModal();
                        resolve(null);
                    }
                },
                {
                    text: confirmText,
                    style: 'primary',
                    onClick: () => {
                        const input = document.getElementById('custom-modal-input');
                        const value = input.value.trim();

                        if (required && !value) {
                            input.classList.add('error');
                            input.focus();
                            return;
                        }

                        this.closeModal();
                        resolve(value);
                    }
                }
            ], true);

            this.showModal(modal);

            // Focus input after modal is shown
            setTimeout(() => {
                const input = document.getElementById('custom-modal-input');
                if (input) {
                    input.focus();
                    if (type !== 'textarea') input.select();
                }
            }, 100);
        });
    }

    /**
     * Success Modal
     */
    success(message, title = 'Erfolg') {
        return new Promise((resolve) => {
            const content = `
                <div class="custom-modal-icon success">
                    <i class="fas fa-check-circle"></i>
                </div>
                ${customModalMessage(message)}
            `;

            const modal = this.createModal(title, content, [
                {
                    text: 'OK',
                    style: 'success',
                    onClick: () => {
                        this.closeModal();
                        resolve(true);
                    }
                }
            ]);
            this.showModal(modal);
        });
    }

    /**
     * Error Modal
     */
    error(message, title = 'Fehler') {
        return new Promise((resolve) => {
            const content = `
                <div class="custom-modal-icon error">
                    <i class="fas fa-exclamation-circle"></i>
                </div>
                ${customModalMessage(message)}
            `;

            const modal = this.createModal(title, content, [
                {
                    text: 'OK',
                    style: 'danger',
                    onClick: () => {
                        this.closeModal();
                        resolve(true);
                    }
                }
            ]);
            this.showModal(modal);
        });
    }

    createModal(title, content, buttons = [], hasInput = false) {
        const buttonStyles = {
            primary: 'background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%); color: white;',
            secondary: 'background: #6b7280; color: white;',
            success: 'background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white;',
            danger: 'background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); color: white;'
        };

        const buttonsHtml = buttons.map(btn => {
            const style = buttonStyles[btn.style] || buttonStyles.secondary;
            return `
                <button class="custom-modal-btn" data-action="${customModalEscape(btn.text)}" style="${style}">
                    ${customModalEscape(btn.text)}
                </button>
            `;
        }).join('');

        const modalHtml = `
            <div class="custom-modal-overlay" onclick="event.target === this && customModal.closeModal()">
                <div class="custom-modal-box">
                    <div class="custom-modal-header">
                        <h3 class="custom-modal-title">${customModalEscape(title)}</h3>
                        <button class="custom-modal-close" onclick="customModal.closeModal()">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    <div class="custom-modal-body">
                        ${typeof content === 'string' ? content : `<p class="custom-modal-message">${content}</p>`}
                    </div>
                    <div class="custom-modal-footer">
                        ${buttonsHtml}
                    </div>
                </div>
            </div>
        `;

        const wrapper = document.createElement('div');
        wrapper.innerHTML = modalHtml;
        const modalElement = wrapper.firstElementChild;

        // Attach button click handlers
        buttons.forEach(btn => {
            const buttonElement = modalElement.querySelector(`[data-action="${CSS.escape(btn.text)}"]`);
            if (buttonElement) {
                buttonElement.onclick = btn.onClick;
            }
        });

        // Handle Enter key for single button modals
        if (buttons.length === 1 || hasInput) {
            modalElement.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' && !e.shiftKey) {
                    const primaryButton = buttons.find(b => b.style === 'primary') || buttons[buttons.length - 1];
                    if (primaryButton) {
                        e.preventDefault();
                        primaryButton.onClick();
                    }
                }
            });
        }

        return modalElement;
    }

    showModal(modal) {
        this.modalContainer.innerHTML = '';
        this.modalContainer.appendChild(modal);

        // Animate in
        requestAnimationFrame(() => {
            modal.classList.add('show');
        });

        // Prevent body scroll
        document.body.style.overflow = 'hidden';
    }

    closeModal() {
        const overlay = this.modalContainer.querySelector('.custom-modal-overlay');
        if (overlay) {
            overlay.classList.add('closing');
            // Passend zur Ausblend-Dauer in custom-modals.css (150 ms). Nur diesen Dialog entfernen: Öffnet
            // gleich danach ein neuer (Bestätigung → Hinweis), darf das Aufräumen ihn nicht mitnehmen.
            setTimeout(() => {
                overlay.remove();
                if (!this.modalContainer.querySelector('.custom-modal-overlay')) {
                    document.body.style.overflow = '';
                }
            }, 160);
        }
    }
}

// Create global instance
const customModal = new CustomModal();

// Override native functions (optional - nur aktivieren wenn gewünscht)
// window.alert = (msg) => customModal.alert(msg);
// window.confirm = (msg) => customModal.confirm(msg);
// window.prompt = (msg, defaultValue) => customModal.prompt(msg, 'Eingabe', defaultValue);