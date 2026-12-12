<?php
// Help & Contact page content. Form processing remains in public/help-contact.php.
$escape = static function ($value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$faqs = [
    [
        'question' => 'How do I book a train ticket?',
        'answer' => 'Search for your route and date, choose a train and class, pick your seats, enter passenger details and pay. Your e-ticket is issued immediately after payment.'
    ],
    [
        'question' => 'How do I cancel a booking and get a refund?',
        'answer' => 'Open My Bookings and check whether the booking is eligible for cancellation. The available refund amount and status are shown with the booking details before you confirm.'
    ],
    [
        'question' => 'Are there discounts for children and seniors?',
        'answer' => 'Any concessions or promotional discounts will be shown during checkout when they are available. Review the applicable terms before confirming your booking.'
    ],
    [
        'question' => 'Which payment methods are accepted?',
        'answer' => "The checkout page displays the available payment methods. The current prototype demonstrates card, online banking and e-wallet payment options."
    ],
    [
        'question' => 'I did not receive my e-ticket. What should I do?',
        'answer' => 'Check your spam folder, then open My Bookings and select the e-ticket for your reservation. If it is still unavailable, submit an enquiry using this page.'
    ],
    [
        'question' => 'Can I change my seat after booking?',
        'answer' => 'Seat changes depend on the booking status and available seats. If no change option is shown in My Bookings, submit an enquiry for assistance.'
    ],
    [
        'question' => 'How early should I arrive at the station?',
        'answer' => 'Check your e-ticket for the departure time and boarding information. Arrive early enough to locate your platform and prepare for boarding.'
    ],
    [
        'question' => 'How much luggage can I bring?',
        'answer' => 'Luggage allowances depend on the applicable railway travel policy. Check the latest operator guidance before travelling.'
    ]
];

$formMessage = $formMessage ?? '';
$formMessageType = $formMessageType ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Help & Contact | RailMY</title>
    <link rel="stylesheet" href="assets/css/m5-help.css">
    <link rel="stylesheet" href="assets/css/passenger-nav.css">
    <script src="assets/js/m5_faq.js" defer></script>
</head>
<body>
<?php $navActive = 'help'; require __DIR__ . '/../partials/passenger_nav.php'; ?>

<main class="m5-help-page">
    <header class="m5-help-heading">
        <h1>Help &amp; contact</h1>
        <p>Find quick answers or send us an enquiry. We reply within one working day.</p>
    </header>

    <div class="m5-help-layout">
        <section class="m5-help-left" aria-label="Frequently asked questions">
            <div class="m5-help-search-block">
                <label class="m5-help-label" for="faqSearch">Search FAQs</label>
                <input
                    id="faqSearch"
                    class="m5-help-input"
                    type="search"
                    placeholder="e.g. refund, child fare, baggage"
                    autocomplete="off"
                >
            </div>

            <p class="m5-help-count" id="faqCount" aria-live="polite"><?= count($faqs) ?> question(s) shown</p>

            <div class="m5-help-no-results m5-help-card" id="noResults" hidden>
                <strong id="noResultsTitle">No FAQs match your search.</strong>
                <p>Send us your question using the contact form.</p>
            </div>

            <div class="m5-help-faq-list" id="faqList">
                <?php foreach ($faqs as $index => $faq): ?>
                    <article class="m5-help-faq-item<?= $index === 0 ? ' open' : '' ?>" data-faq-item>
                        <button
                            class="m5-help-question"
                            type="button"
                            aria-expanded="<?= $index === 0 ? 'true' : 'false' ?>"
                        >
                            <span><?= $escape($faq['question']) ?></span>
                            <span class="m5-help-icon" aria-hidden="true"><?= $index === 0 ? '−' : '+' ?></span>
                        </button>
                        <div class="m5-help-answer"<?= $index === 0 ? '' : ' hidden' ?>>
                            <?= $escape($faq['answer']) ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <aside class="m5-help-right">
            <section class="m5-help-card" aria-label="Contact form">
                <h2 class="m5-help-section-title">Contact us</h2>

                <?php if ($formMessage !== ''): ?>
                    <div id="formMessage" class="m5-help-alert <?= $formMessageType === 'success' ? 'success' : 'error' ?>" role="status" aria-live="polite">
                        <?= $escape($formMessage) ?>
                    </div>
                <?php endif; ?>

                <form id="contactForm" class="m5-help-form" method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?= $escape(csrf_token()) ?>">

                    <div class="m5-help-field">
                        <label class="m5-help-label" for="contactName">Name</label>
                        <input class="m5-help-input" id="contactName" type="text" name="fullname" maxlength="100" required>
                    </div>

                    <div class="m5-help-field">
                        <label class="m5-help-label" for="contactEmail">Email</label>
                        <input class="m5-help-input" id="contactEmail" type="email" name="email" maxlength="100" required>
                    </div>

                    <div class="m5-help-field">
                        <label class="m5-help-label" for="contactSubject">Subject</label>
                        <select class="m5-help-input" id="contactSubject" name="subject" required>
                            <option value="">Select a subject</option>
                            <option value="Booking or payment">Booking or payment</option>
                            <option value="Cancellation and refund">Cancellation and refund</option>
                            <option value="E-ticket problem">E-ticket problem</option>
                            <option value="Lost property">Lost property</option>
                            <option value="Feedback">Feedback</option>
                        </select>
                    </div>

                    <div class="m5-help-field">
                        <label class="m5-help-label" for="contactMessage">Message</label>
                        <textarea
                            class="m5-help-input m5-help-textarea"
                            id="contactMessage"
                            name="message"
                            maxlength="5000"
                            placeholder="Include your booking reference if you have one"
                            required
                        ></textarea>
                    </div>

                    <button class="m5-help-submit" type="submit">Submit enquiry</button>
                </form>
            </section>

            <section class="m5-help-card" aria-label="Support details">
                <h2 class="m5-help-section-title">Support details</h2>
                <dl class="m5-help-details">
                    <dt>Hotline</dt>
                    <dd>1-300-88-7245 (sample)</dd>

                    <dt>Email</dt>
                    <dd><a href="mailto:help@railmy.demo">help@railmy.demo</a></dd>

                    <dt>Hours</dt>
                    <dd>Daily, 7:00 AM - 10:00 PM</dd>

                    <dt>Counter</dt>
                    <dd>KL Sentral Level 2, Ticketing Hall</dd>
                </dl>
                <p class="m5-help-note">The hotline and support details shown are sample contact information.</p>
            </section>
        </aside>
    </div>
</main>

<?php require __DIR__ . '/../partials/passenger_footer.php'; ?>
</body>
</html>
