<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="Pay for services with Airlipa escrow. Agree on the work, fund the payment, and release it when the service is complete.">
        <meta name="theme-color" content="#f7f6f3">

        <title>Airlipa — Payments that move with you</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <header class="topbar">
            <a class="brand" href="#top" aria-label="Airlipa home">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M5 17.5 11.1 5.8a1 1 0 0 1 1.8 0L19 17.5M8.2 12.5h7.6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <span>Airlipa</span>
            </a>

            <nav class="desktop-nav" aria-label="Main navigation">
                <a href="#top">Home</a>
                <a href="#payments">Escrow</a>
                <a href="#developers">Developers</a>
                <a href="#business">Business</a>
                <a href="#faq">FAQs</a>
                <a href="{{ route('login') }}">Log in</a>
            </nav>

            <a class="button button-primary header-cta" href="#contact">
                Talk to our team
                <span class="button-arrow" aria-hidden="true">↗</span>
            </a>

            <details class="mobile-menu">
                <summary aria-label="Open navigation menu">
                    <span></span>
                    <span></span>
                </summary>
                <nav aria-label="Mobile navigation">
                    <a href="#top">Home</a>
                    <a href="#payments">Escrow</a>
                    <a href="#developers">Developers</a>
                    <a href="#business">Business</a>
                    <a href="#faq">FAQs</a>
                    <a href="{{ route('register') }}">Create an account</a>
                    <a href="{{ route('login') }}">Log in</a>
                    <a href="#contact">Talk to our team</a>
                </nav>
            </details>
        </header>

        <main>
            <section class="intro" id="top" aria-labelledby="intro-title">
                <div class="intro-glow" aria-hidden="true"></div>
                <div class="intro-inner">
                    <div class="intro-copy">
                        <p class="eyebrow"><span></span> Service payments, made clearer</p>
                        <h1 id="intro-title">Pay for any service. <span>Keep payment in escrow.</span></h1>
                        <p class="intro-description">
                            Agree on the work, fund the escrow, and release payment when the service is complete. Keep each step clear for both sides.
                        </p>
                        <div class="intro-actions">
                            <a class="button button-primary" href="{{ route('register') }}">
                                Create an account
                                <span class="button-arrow" aria-hidden="true">↗</span>
                            </a>
                            <a class="text-link" href="#how-it-works">How it works <span aria-hidden="true">↓</span></a>
                        </div>
                        <p class="intro-note"><span class="note-check" aria-hidden="true">✓</span> Clear steps from funding to release</p>
                    </div>

                    <div class="payments-visual" aria-label="Airlipa service escrow preview">
                        <div class="visual-orbit orbit-one"></div>
                        <div class="visual-orbit orbit-two"></div>
                        <article class="balance-card">
                            <div class="balance-top">
                                <span class="balance-icon" aria-hidden="true">A</span>
                                <span class="balance-label">Service escrow</span>
                                <span class="escrow-status"><i></i> FUNDED</span>
                            </div>
                            <p class="balance-amount">$1,250<span>.00</span></p>
                            <p class="escrow-service">Brand identity design <span>·</span> Jordan M.</p>
                            <div class="escrow-progress" aria-label="One of three service steps complete">
                                <div class="progress-track"><span></span></div>
                                <div class="progress-labels"><span>Funded</span><span>Work in progress</span><span>Release</span></div>
                            </div>
                            <div class="balance-footer"><span>Payment status</span><span>Held in escrow</span></div>
                        </article>
                        <div class="activity-card activity-in">
                            <span class="activity-icon icon-in" aria-hidden="true">✓</span>
                            <span><b>Escrow funded</b><small>Payment received</small></span>
                            <strong>$1,250</strong>
                        </div>
                        <div class="activity-card activity-out">
                            <span class="activity-icon icon-out" aria-hidden="true">↗</span>
                            <span><b>TZS service escrow</b><small>Example amount</small></span>
                            <strong>TZS 125,000</strong>
                        </div>
                        <div class="visual-caption"><span></span> Payment follows the agreed service terms</div>
                    </div>
                </div>

                <div class="payment-strip" id="payments">
                    <div class="strip-label">One escrow for services like</div>
                    <div class="strip-items">
                        <span><i>Fr</i> Freelance projects</span>
                        <span><i>Cr</i> Creative work</span>
                        <span><i>Hm</i> Home services</span>
                        <span><i>Co</i> Consulting</span>
                        <span><i>Mo</i> More services</span>
                    </div>
                </div>
            </section>

            <section class="developer-section" id="developers" aria-labelledby="developer-title">
                <div class="section-container developer-layout">
                    <div class="developer-copy">
                        <p class="eyebrow eyebrow-dark"><span></span> FOR DEVELOPERS</p>
                        <h2 id="developer-title">Escrow flows that fit your product.</h2>
                        <p class="section-description">
                            Add service payments to your platform with an API designed around clear terms, funded escrows, and release steps.
                        </p>
                        <div class="developer-actions">
                            <a class="button button-primary" href="#contact">Build with Airlipa <span class="button-arrow" aria-hidden="true">↗</span></a>
                            <a class="button button-dark-outline" href="#how-it-works">How escrow works <span aria-hidden="true">↗</span></a>
                        </div>
                        <div class="built-for">
                            <p>MADE FOR SERVICE PAYMENTS</p>
                            <div class="built-list">
                                <article>
                                    <span class="built-icon" aria-hidden="true">▦</span>
                                    <span><b>Clients &amp; providers</b><small>Clear payment steps for both sides.</small></span>
                                </article>
                                <article>
                                    <span class="built-icon" aria-hidden="true">◈</span>
                                    <span><b>Agencies &amp; marketplaces</b><small>Manage service work at scale.</small></span>
                                </article>
                                <article>
                                    <span class="built-icon" aria-hidden="true">⌘</span>
                                    <span><b>Service platforms</b><small>Bring escrow into your workflow.</small></span>
                                </article>
                            </div>
                        </div>
                    </div>

                    <div class="code-window" aria-label="Airlipa API code example">
                        <div class="code-topbar">
                            <span class="window-dots" aria-hidden="true"><i></i><i></i><i></i></span>
                            <span>escrows.create.js</span>
                            <span class="language-tag">JavaScript</span>
                        </div>
                        <pre><code><span class="code-comment">// Create an escrow for a service</span>
<span class="code-keyword">const</span> escrow = <span class="code-keyword">await</span> airlipa.escrows.<span class="code-method">create</span>({
  service: <span class="code-string">'Brand identity design'</span>,
  amount: <span class="code-number">125000</span>,
  currency: <span class="code-string">'TZS'</span>,
  provider_id: <span class="code-string">'provider_2048'</span>,
  milestones: [<span class="code-string">'Design'</span>, <span class="code-string">'Delivery'</span>]
});

<span class="code-keyword">return</span> escrow.status;
<span class="code-comment">// → 'funds_held'</span></code></pre>
                        <div class="code-status"><span>200 OK · 184ms</span><span><i></i> Escrow created</span></div>
                    </div>
                </div>
            </section>

            <section class="capabilities section-container" id="how-it-works" aria-labelledby="capabilities-title">
                <div class="section-heading">
                    <p class="eyebrow"><span></span> A better way to pay for services</p>
                    <h2 id="capabilities-title">Clear steps. Payment on your terms.</h2>
                    <p>Set expectations up front, follow progress, and make the payment process easier for clients and service providers.</p>
                </div>
                <div class="capability-grid" id="business">
                    <article class="capability-card">
                        <span class="capability-icon icon-blue" aria-hidden="true">01</span>
                        <span class="card-index">01 / AGREE</span>
                        <h3>Set the service terms</h3>
                        <p>Confirm the work, price, timing, and any milestones before payment starts.</p>
                        <a href="#contact" aria-label="Learn about agreeing service terms">Learn more <span aria-hidden="true">↗</span></a>
                    </article>
                    <article class="capability-card">
                        <span class="capability-icon icon-violet" aria-hidden="true">02</span>
                        <span class="card-index">02 / FUND</span>
                        <h3>Fund the service escrow</h3>
                        <p>Place the agreed payment into escrow while the provider completes the work.</p>
                        <a href="#contact" aria-label="Learn about funding escrow">Learn more <span aria-hidden="true">↗</span></a>
                    </article>
                    <article class="capability-card">
                        <span class="capability-icon icon-green" aria-hidden="true">03</span>
                        <span class="card-index">03 / RELEASE</span>
                        <h3>Approve and release payment</h3>
                        <p>Review the completed service, then release payment according to your agreement.</p>
                        <a href="#contact" aria-label="Learn about releasing escrow payment">Learn more <span aria-hidden="true">↗</span></a>
                    </article>
                </div>
            </section>

            <section class="faq-section" id="faq" aria-labelledby="faq-title">
                <div class="section-container faq-layout">
                    <div class="faq-intro">
                        <p class="eyebrow"><span></span> GOOD TO KNOW</p>
                        <h2 id="faq-title">Escrow, explained.</h2>
                        <p>Get a clearer picture of how service payments work with Airlipa.</p>
                        <a class="text-link" href="#contact">Get in touch <span aria-hidden="true">↗</span></a>
                    </div>
                    <div class="faq-list">
                        <details>
                            <summary>What is an Airlipa service escrow?<span aria-hidden="true"></span></summary>
                            <p>It is a payment arrangement where the client funds the agreed amount before work begins, and payment is released based on the agreed completion terms.</p>
                        </details>
                        <details>
                            <summary>How does the escrow process work?<span aria-hidden="true"></span></summary>
                            <p>The client and provider agree on the service details, the client funds the escrow, and payment is released when the work is approved under those terms.</p>
                        </details>
                        <details>
                            <summary>Can I use Airlipa for different kinds of services?<span aria-hidden="true"></span></summary>
                            <p>Airlipa is designed for a wide range of services, from freelance and creative work to consulting and home services. Set a clear scope and terms before funding.</p>
                        </details>
                        <details>
                            <summary>When does the provider receive payment?<span aria-hidden="true"></span></summary>
                            <p>Payment is released after the client approves the completed service, according to the agreed terms.</p>
                        </details>
                    </div>
                </div>
            </section>
        </main>

        <footer class="site-footer" id="contact">
            <div class="section-container footer-main">
                <div class="footer-brand">
                    <a class="brand" href="#top" aria-label="Airlipa home">
                        <span class="brand-mark" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none">
                                <path d="M5 17.5 11.1 5.8a1 1 0 0 1 1.8 0L19 17.5M8.2 12.5h7.6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                        <span>Airlipa</span>
                    </a>
                    <p>Escrow payments for services, made clearer.</p>
                </div>
                <div class="footer-links">
                    <div><b>Explore</b><a href="#payments">Service escrow</a><a href="#developers">Developers</a><a href="#business">How it works</a></div>
                    <div><b>Company</b><a href="#faq">FAQs</a><a href="#contact">Contact</a></div>
                </div>
                <a class="button button-primary footer-cta" href="#contact">Let’s talk <span class="button-arrow" aria-hidden="true">↗</span></a>
            </div>
            <div class="section-container footer-bottom">
                <span>© {{ date('Y') }} Airlipa. All rights reserved.</span>
                <span>Services, payments, and clear terms.</span>
            </div>
        </footer>
    </body>
</html>
