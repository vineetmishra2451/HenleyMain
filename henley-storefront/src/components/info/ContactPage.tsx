"use client";

import React, { useState } from "react";
import Button from "../Button";
import { apiFetch } from "@/utils/apiClient";

export default function ContactPage() {
  const [fullName, setFullName] = useState("");
  const [email, setEmail] = useState("");
  const [subject, setSubject] = useState("Orders & Inquiries");
  const [message, setMessage] = useState("");
  const [errors, setErrors] = useState<{ [key: string]: string }>({});
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [isSubmitted, setIsSubmitted] = useState(false);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    const newErrors: { [key: string]: string } = {};

    if (!fullName.trim()) newErrors.fullName = "Please enter your name.";
    if (!email || !/\S+@\S+\.\S+/.test(email)) {
      newErrors.email = "Please enter a valid email address.";
    }
    if (!message.trim() || message.trim().length < 10) {
      newErrors.message = "Please enter a message of at least 10 characters.";
    }

    if (Object.keys(newErrors).length > 0) {
      setErrors(newErrors);
      return;
    }

    setErrors({});
    setIsSubmitting(true);

    try {
      await apiFetch("/api/contact", {
        method: "POST",
        body: JSON.stringify({
          name: fullName.trim(),
          email: email.trim(),
          subject,
          message: message.trim(),
        }),
      });
      setIsSubmitted(true);
      setFullName("");
      setEmail("");
      setMessage("");
    } catch (err) {
      setErrors({
        form: err instanceof Error ? err.message : "Unable to submit your message. Please try again.",
      });
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <div className="bg-ivory min-h-screen">
      <div className="henley-container pt-6 pb-2">
        <nav
          aria-label="Breadcrumbs"
          className="flex items-center gap-2 text-xs font-sans text-charcoal/50"
        >
          <a href="/" className="hover:text-maroon transition-colors">
            Home
          </a>
          <span className="text-charcoal/30">/</span>
          <span className="text-charcoal font-medium">Contact Us</span>
        </nav>
      </div>

      <header className="henley-container py-8 lg:py-12 border-b border-border/80 text-center max-w-2xl mx-auto space-y-2">
        <p className="text-eyebrow text-gold font-medium tracking-[0.14em]">
          Concierge & Inquiries
        </p>
        <h1 className="font-serif text-3xl sm:text-4xl text-charcoal font-normal">
          We Welcome Your Message
        </h1>
        <p className="text-xs sm:text-sm text-charcoal/65 leading-relaxed">
          Whether inquiring about orders, private reserves, wholesale partnerships, or brewing guidance, our concierge team is at your service.
        </p>
      </header>

      <div className="henley-container py-10 lg:py-16">
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-14 items-start">
          <div className="lg:col-span-7 bg-white rounded-2xl border border-border p-6 sm:p-10 shadow-subtle space-y-6">
            <div>
              <h2 className="font-serif text-2xl text-charcoal mb-1">Send an Inquiry</h2>
              <p className="text-xs font-sans text-charcoal/60">
                Responses are dispatched within 24 business hours.
              </p>
            </div>

            {isSubmitted ? (
              <div className="p-6 bg-success/10 border border-success/30 rounded-xl text-center space-y-3 animate-fade-in">
                <div className="w-12 h-12 mx-auto rounded-full bg-success/20 text-success flex items-center justify-center">
                  <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5">
                    <polyline points="20 6 9 17 4 12" />
                  </svg>
                </div>
                <h3 className="font-serif text-lg text-charcoal">Message Received</h3>
                <p className="text-xs font-sans text-charcoal/70 max-w-sm mx-auto">
                  Thank you for writing to Henley. Our concierge team has recorded your inquiry and will respond shortly.
                </p>
                <Button
                  variant="secondary"
                  className="!text-xs !py-2"
                  onClick={() => setIsSubmitted(false)}
                >
                  Send Another Message
                </Button>
              </div>
            ) : (
              <form onSubmit={handleSubmit} className="space-y-4">
                {errors.form && (
                  <div className="p-3 rounded-lg bg-danger/10 border border-danger/30 text-xs font-sans text-danger">
                    {errors.form}
                  </div>
                )}

                <div className="space-y-1">
                  <label className="block text-xs font-sans font-semibold uppercase tracking-[0.08em] text-charcoal/70">
                    Your Name
                  </label>
                  <input
                    type="text"
                    value={fullName}
                    onChange={(e) => {
                      setFullName(e.target.value);
                      setErrors((prev) => ({ ...prev, fullName: "" }));
                    }}
                    placeholder="Your full name"
                    className="w-full px-3.5 py-2.5 text-xs font-sans rounded-lg border border-border bg-white text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
                  />
                  {errors.fullName && <p className="text-[11px] font-sans text-danger">{errors.fullName}</p>}
                </div>

                <div className="space-y-1">
                  <label className="block text-xs font-sans font-semibold uppercase tracking-[0.08em] text-charcoal/70">
                    Email Address
                  </label>
                  <input
                    type="email"
                    value={email}
                    onChange={(e) => {
                      setEmail(e.target.value);
                      setErrors((prev) => ({ ...prev, email: "" }));
                    }}
                    placeholder="name@example.com"
                    className="w-full px-3.5 py-2.5 text-xs font-sans rounded-lg border border-border bg-white text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
                  />
                  {errors.email && <p className="text-[11px] font-sans text-danger">{errors.email}</p>}
                </div>

                <div className="space-y-1">
                  <label className="block text-xs font-sans font-semibold uppercase tracking-[0.08em] text-charcoal/70">
                    Subject
                  </label>
                  <select
                    value={subject}
                    onChange={(e) => setSubject(e.target.value)}
                    className="w-full px-3.5 py-2.5 text-xs font-sans rounded-lg border border-border bg-white text-charcoal focus:outline-none focus:border-maroon"
                  >
                    <option value="Orders & Inquiries">Orders & Inquiries</option>
                    <option value="Private Reserve & Gifting">Private Reserve & Gifting</option>
                    <option value="Wholesale & Estate Partnerships">Wholesale & Estate Partnerships</option>
                    <option value="Shipping & Delivery">Shipping & Delivery</option>
                  </select>
                </div>

                <div className="space-y-1">
                  <label className="block text-xs font-sans font-semibold uppercase tracking-[0.08em] text-charcoal/70">
                    Message
                  </label>
                  <textarea
                    rows={5}
                    value={message}
                    onChange={(e) => {
                      setMessage(e.target.value);
                      setErrors((prev) => ({ ...prev, message: "" }));
                    }}
                    placeholder="Please share how we may assist your botanical journey..."
                    className="w-full px-3.5 py-2.5 text-xs font-sans rounded-lg border border-border bg-white text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon resize-y"
                  />
                  {errors.message && <p className="text-[11px] font-sans text-danger">{errors.message}</p>}
                </div>

                <Button
                  type="submit"
                  variant="primary"
                  className="w-full !h-12 !text-xs !tracking-wider"
                  disabled={isSubmitting}
                >
                  {isSubmitting ? "Sending Inquiry..." : "Send Message →"}
                </Button>
              </form>
            )}
          </div>

          <div className="lg:col-span-5 space-y-6">
            <div className="bg-sand/40 border border-border rounded-2xl p-6 sm:p-8 space-y-5 text-xs font-sans">
              <h2 className="font-serif text-xl text-charcoal border-b border-border/70 pb-3">
                Concierge & Fulfilment Desk
              </h2>

              <div className="space-y-4">
                <div>
                  <p className="font-semibold text-charcoal">Fulfilment & Tea Vault</p>
                  <p className="text-charcoal/65 leading-relaxed">
                    Henley Botanical Reserve<br />
                    Darjeeling / Siliguri Fulfilment Hub, West Bengal, India
                  </p>
                </div>

                <div>
                  <p className="font-semibold text-charcoal">Concierge Email</p>
                  <a href="mailto:concierge@henleytea.com" className="text-maroon hover:underline">
                    concierge@henleytea.com
                  </a>
                </div>

                <div>
                  <p className="font-semibold text-charcoal">Support Line</p>
                  <p className="text-charcoal/65">+91 800 436 539</p>
                </div>

                <div>
                  <p className="font-semibold text-charcoal">Operating Hours</p>
                  <p className="text-charcoal/65">Monday – Saturday: 09:00 – 18:00 IST</p>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
