import '@hotwired/turbo';
import './stimulus.ts';
import './bootstrap.ts';
import * as Sentry from '@sentry/browser';
import { initSentry } from './sentry.ts';
import { trans } from './translator.ts';

// The email is not part of the Sentry user (only the id is), so the form's own prefill stays empty.
// Fill the field here instead, the user can still clear it before sending.
function prefillFeedbackEmail(): void {
    const email =
        document.querySelector<HTMLMetaElement>('meta[name="user-email"]')
            ?.content ?? '';
    const input = document
        .getElementById('sentry-feedback')
        ?.shadowRoot?.querySelector<HTMLInputElement>('input[name="email"]');
    if (email && input && !input.value) {
        input.value = email;
    }
}

const feedbackIntegration = Sentry.feedbackIntegration({
    showName: false,
    showEmail: true,
    isEmailRequired: false,
    autoInject: false,
    triggerLabel: trans('Report feedback'),
    triggerAriaLabel: trans('Report feedback'),
    formTitle: trans('Report feedback'),
    submitButtonLabel: trans('Send feedback'),
    cancelButtonLabel: trans('Cancel'),
    confirmButtonLabel: trans('Confirm'),
    addScreenshotButtonLabel: trans('Add a screenshot'),
    removeScreenshotButtonLabel: trans('Remove screenshot'),
    nameLabel: trans('Name'),
    namePlaceholder: trans('Name'),
    emailLabel: trans('Email'),
    emailPlaceholder: trans('your.email@example.org'),
    messageLabel: trans('Description'),
    messagePlaceholder: trans("What's the bug? What did you expect?"),
    isRequiredLabel: trans('(required)'),
    successMessageText: trans('Thank you for your report!'),
    onFormOpen: prefillFeedbackEmail,
});

initSentry([feedbackIntegration]);

// autoInject is unreliable in Sentry v10 due to the setupOnce guard; mount manually.
feedbackIntegration.createWidget();

const syncFeedbackTheme = (): void => {
    const theme = document.documentElement.getAttribute('data-bs-theme');
    feedbackIntegration.setTheme(theme === 'dark' ? 'dark' : 'light');
};
syncFeedbackTheme();
new MutationObserver(syncFeedbackTheme).observe(document.documentElement, {
    attributeFilter: ['data-bs-theme'],
});

// Turbo swaps <body> on navigation, which drops the widget's host element. Re-attach the same
// element (it keeps its shadow root and open form state) to the new body.
const feedbackHost = document.getElementById('sentry-feedback');
document.addEventListener('turbo:render', () => {
    if (feedbackHost && !document.body.contains(feedbackHost)) {
        document.body.appendChild(feedbackHost);
    }
});
