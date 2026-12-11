
<?php
$escape = static function ($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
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
    ]
];
?>

<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        
        <title>Help & Contact | RailMY</title>
            <link rel="stylesheet" href="assets/css/m5.css">
            <link rel="stylesheet" href="assets/css/m5-help.css">
    </head>

<body>

<nav class="navbar">
    <a href="home.php" class="logo">Rail<span>MY</span></a>

    <div class="nav-links">
        <a href="home.php">Home</a>
        <a href="train-search.php">Search Trains</a>
        <a href="bookings.php">My Bookings</a>
        <a href="help-contact.php" class="active">Help</a>
        <a href="passenger-profile.php">My Profile</a>
    </div>
</nav>

<main class="page">

    <div class="page-heading">
        <h1>Help & Contact</h1>
        <p>
            Find answers to common questions or send us an enquiry.
            We are here to help.
        </p>
    </div>

    <div class="help-layout">

        <!-- Frequently Asked Questions -->
        <section class="card">

            <div class="card-heading">
                <h2>Frequently Asked Questions</h2>
                <p>Browse common questions about using RailMY.</p>
            </div>

            <input
                type="search"
                id="faqSearch"
                class="search-box"
                placeholder="Search for a question..."
                autocomplete="off"
            >

            <div class="faq-count" id="faqCount">
                <?= count($faqs) ?> questions shown
            </div>

            <div id="faqList">

                <?php foreach ($faqs as $index => $faq): ?>
                    <div class="faq-item <?= $index === 0 ? 'open' : '' ?>">

                        <button
                            type="button"
                            class="faq-question"
                            aria-expanded="<?= $index === 0 ? 'true' : 'false' ?>"
                        >
                            <span><?= $escape($faq['question']) ?></span>
                            <span class="faq-icon">
                                <?= $index === 0 ? '−' : '+' ?>
                            </span>
                        </button>

                        <div class="faq-answer">
                            <?= $escape($faq['answer']) ?>
                        </div>

                    </div>
                <?php endforeach; ?>

            </div>

            <div class="no-results" id="noResults">
                No matching questions found.
            </div>

        </section>

        <!-- Contact Form and Support Details -->
        <section>

            <div class="card">

                <div class="card-heading">
                    <h2>Send Us an Enquiry</h2>
                    <p>Fill in the form and our support team can assist you.</p>
                </div>

                <?php if (!empty($formMessage)): ?>
                    <div class="form-message <?= ($formMessageType ?? '') === 'success' ? 'success' : 'error' ?>">
                        <?= $escape($formMessage) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="help-contact.php">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= $escape(csrf_token()) ?>"
                    >

                    <div class="field">
                        <label for="fullname">Full Name</label>
                        <input
                            type="text"
                            id="fullname"
                            name="fullname"
                            maxlength="100"
                            placeholder="Enter your name"
                            required
                        >
                    </div>

                    <div class="field">
                        <label for="email">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            maxlength="100"
                            placeholder="Enter your email"
                            required
                        >
                    </div>

                    <div class="field">
                        <label for="subject">Subject</label>
                        <select id="subject" name="subject" required>
                            <option value="">Select a subject</option>
                            <option value="Booking Enquiry">Booking Enquiry</option>
                            <option value="Payment Issue">Payment Issue</option>
                            <option value="Cancellation and Refund">Cancellation and Refund</option>
                            <option value="E-ticket Issue">E-ticket Issue</option>
                            <option value="Account Issue">Account Issue</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>

                    <div class="field">
                        <label for="message">Message</label>
                        <textarea
                            id="message"
                            name="message"
                            maxlength="5000"
                            placeholder="Describe your enquiry..."
                            required
                        ></textarea>
                    </div>

                    <button type="submit" class="submit-button">
                        Submit Enquiry
                    </button>

                </form>

            </div>

            <div class="card contact-details">

                <h3>Support Information</h3>

                <div class="contact-item">
                    <div class="contact-icon">@</div>
                    <div>
                        <strong>Email Support</strong>
                        <span>help@railmy.demo</span>
                    </div>
                </div>

                <div class="contact-item">
                    <div class="contact-icon">☎</div>
                    <div>
                        <strong>Support Hotline</strong>
                        <span>1-300-88-7245 (sample)</span>
                    </div>
                </div>

                <div class="contact-item">
                    <div class="contact-icon">◷</div>
                    <div>
                        <strong>Operating Hours</strong>
                        <span>Daily, 7:00 AM – 10:00 PM (sample)</span>
                    </div>
                </div>

                <div class="contact-item">
                    <div class="contact-icon">⌖</div>
                    <div>
                        <strong>Service Counter</strong>
                        <span>KL Sentral, Level 2, Ticketing Hall (sample)</span>
                    </div>
                </div>

            </div>

        </section>

    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const faqItems = document.querySelectorAll('.faq-item');
    const searchInput = document.getElementById('faqSearch');
    const faqCount = document.getElementById('faqCount');
    const noResults = document.getElementById('noResults');

    // Expand or collapse FAQ answers.
    faqItems.forEach(function (item) {
        const button = item.querySelector('.faq-question');
        const icon = item.querySelector('.faq-icon');

        button.addEventListener('click', function () {
            const isOpen = item.classList.toggle('open');

            button.setAttribute('aria-expanded', isOpen);
            icon.textContent = isOpen ? '−' : '+';
        });
    });

    // Search FAQ questions and answers.
    searchInput.addEventListener('input', function () {
        const keyword = searchInput.value.toLowerCase().trim();
        let visibleCount = 0;

        faqItems.forEach(function (item) {
            const text = item.textContent.toLowerCase();
            const matches = text.includes(keyword);

            item.style.display = matches ? '' : 'none';

            if (matches) {
                visibleCount++;
            }
        });

        faqCount.textContent = visibleCount + ' question(s) shown';
        noResults.style.display = visibleCount === 0 ? 'block' : 'none';
    });

});
</script>

</body>
</html>
