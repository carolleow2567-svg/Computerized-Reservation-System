<?php
// Updated M5 FAQ content; contact form processing remains in help-contact.php.
$escape = static function ($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$faqs = [
    [
        'question' => 'How do I book a train ticket?',
        'answer' => 'Search for your route and travel date, select an available train, choose your seat, enter passenger details and complete the payment process. Your booking details will be available after successful booking.'
    ],
    [
        'question' => 'How do I cancel a booking and get a refund?',
        'answer' => 'You can view your bookings through the My Bookings page. If cancellation is available, follow the cancellation instructions shown for your booking. Refund eligibility depends on the applicable booking terms.'
    ],
    [
        'question' => 'Are there discounts for children and seniors?',
        'answer' => 'Available concessions depend on the ticket type and applicable railway policies. Please check the fare information before confirming your booking.'
    ],
    [
        'question' => 'Which payment methods are accepted?',
        'answer' => 'Available payment methods will be displayed during checkout. Please review the options shown before completing your booking.'
    ],
    [
        'question' => 'I did not receive my e-ticket. What should I do?',
        'answer' => 'Check your email inbox and spam folder first. You can also visit My Bookings to check your booking details. If the issue continues, submit an enquiry using this page.'
    ],
    [
        'question' => 'Can I change my seat after booking?',
        'answer' => 'Seat changes depend on booking availability and the system rules. Check your booking details or contact support for assistance.'
    ],
    [
        'question' => 'How early should I arrive at the station?',
        'answer' => 'We recommend arriving early enough to locate your platform and complete any necessary boarding arrangements. Check your ticket for the departure information.'
    ],
    [
        'question' => 'How much luggage can I bring?',
        'answer' => 'Luggage allowances are subject to railway rules. Please check the applicable luggage policy before travelling.'
    ],
    [
        'question' => 'How can I update my passenger profile?',
        'answer' => 'Open Passenger Profile to update your personal information and account details.'
    ],
    [
        'question' => 'How can I change my password?',
        'answer' => 'Open Passenger Profile and use the Change Password section. You must enter your current password first.'
    ]
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Help & Contact | RailMY</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="assets/css/m5-help.css">
    <script src="assets/js/m5_faq.js" defer></script>
    <link rel="stylesheet" href="assets/css/passenger-nav.css">
</head>
<body>
<?php $navActive = 'help'; require __DIR__ . '/../partials/passenger_nav.php'; ?>

<main class="pn-page m5-help-page">
    <header class="m5-help-heading">
        <h1 class="pn-page-heading">Help & Contact</h1>
        <p>Find answers to common questions or send us an enquiry. We are here to help.</p>
    </header>

    <div class="m5-help-layout">
        <section class="m5-help-card m5-help-faq">
            <div class="m5-help-card-heading">
                <div>
                    <h2>Frequently Asked Questions</h2>
                    <p>Browse common questions about using RailMY.</p>
                </div>
                <span class="m5-help-count" id="faqCount"><?= count($faqs) ?> questions shown</span>
            </div>

            <label class="m5-help-sr-only" for="faqSearch">Search frequently asked questions</label>
            <input type="search" id="faqSearch" class="m5-help-search" placeholder="Search for a question..." autocomplete="off">

            <div id="faqList">
                <?php foreach ($faqs as $index => $faq): ?>
                    <article class="m5-help-faq-item <?= $index === 0 ? 'open' : '' ?>">
                        <button type="button" class="m5-help-question" aria-expanded="<?= $index === 0 ? 'true' : 'false' ?>">
                            <span><?= $escape($faq['question']) ?></span>
                            <span class="m5-help-icon" aria-hidden="true"><?= $index === 0 ? '−' : '+' ?></span>
                        </button>
                        <div class="m5-help-answer"><?= $escape($faq['answer']) ?></div>
                    </article>
                <?php endforeach; ?>
            </div>

            <p class="m5-help-no-results" id="noResults" hidden>No matching questions found. Try another keyword.</p>
        </section>

        <div class="m5-help-side">
            <section class="m5-help-card">
                <div class="m5-help-card-heading">
                    <div>
                        <h2>Contact Information</h2>
                        <p>Reach our support team for assistance.</p>
                    </div>
                </div>

                <div class="m5-help-contact-item">
                    <span class="m5-help-contact-icon" aria-hidden="true">@</span>
                    <div><strong>Email Support</strong><a href="mailto:support@crs.com">support@crs.com</a></div>
                </div>
                <div class="m5-help-contact-item">
                    <span class="m5-help-contact-icon" aria-hidden="true">☎</span>
                    <div><strong>Phone Support</strong><span>+60 3-0000 0000</span></div>
                </div>
                <div class="m5-help-contact-item">
                    <span class="m5-help-contact-icon" aria-hidden="true">◷</span>
                    <div><strong>Operating Hours</strong><span>Monday - Friday, 9:00 AM - 5:00 PM</span></div>
                </div>
                <div class="m5-help-contact-item">
                    <span class="m5-help-contact-icon" aria-hidden="true">⌖</span>
                    <div><strong>Support Centre</strong><span>We are ready to assist with reservations and account enquiries.</span></div>
                </div>
                <p class="m5-help-note">Contact details are sample placeholders and should be replaced with the project's official details.</p>
            </section>

            <section class="m5-help-card">
                <div class="m5-help-card-heading">
                    <div>
                        <h2>Send Us a Message</h2>
                        <p>Complete the form and our team can assist you.</p>
                    </div>
                </div>

                <form id="contactForm" class="m5-help-form" method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?= $escape(csrf_token()) ?>">

                    <div class="m5-help-field">
                        <label for="contactName">Full Name</label>
                        <input type="text" id="contactName" name="fullname" maxlength="100" placeholder="Enter your full name" required>
                    </div>
                    <div class="m5-help-field">
                        <label for="contactEmail">Email Address</label>
                        <input type="email" id="contactEmail" name="email" maxlength="100" placeholder="Enter your email address" required>
                    </div>
                    <div class="m5-help-field">
                        <label for="contactSubject">Subject</label>
                        <select id="contactSubject" name="subject" required>
                            <option value="">Select a subject</option>
                            <option value="Booking Enquiry">Booking Enquiry</option>
                            <option value="Payment Issue">Payment Issue</option>
                            <option value="Cancellation and Refund">Cancellation and Refund</option>
                            <option value="E-ticket Issue">E-ticket Issue</option>
                            <option value="Account Issue">Account Issue</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div class="m5-help-field">
                        <label for="contactMessage">Your Message</label>
                        <textarea id="contactMessage" name="message" maxlength="5000" placeholder="Describe your enquiry..." required></textarea>
                    </div>

                    <button type="submit" class="m5-help-submit">Send Message</button>
                    <p id="formMessage" class="m5-help-form-message <?= ($formMessageType ?? '') === 'success' ? 'success' : (($formMessageType ?? '') === 'error' ? 'error' : '') ?>" role="status" aria-live="polite">
                        <?= $escape($formMessage ?? '') ?>
                    </p>
                </form>
            </section>
        </div>
    </div>
</main>

<?php require __DIR__ . '/../partials/passenger_footer.php'; ?>
</body>
</html>
