"use client";

import React, { useState } from "react";
import Logo from "./Logo";
import Button from "./Button";
import { apiFetch } from "@/utils/apiClient";

/* ================================================================
   FOOTER
   ================================================================ */

const FOOTER_COLUMNS = [
  {
    title: "Collections",
    links: [
      { label: "All Reserves (22)", href: "/shop" },
      { label: "Tea (2)", href: "/collections?cat=tea" },
      { label: "Herbs & Spices (12)", href: "/collections?cat=herbs-spices" },
      { label: "Flours & Grains (4)", href: "/collections?cat=flours-grains" },
      { label: "Cooking Essentials (3)", href: "/collections?cat=cooking-essentials" },
      { label: "Cocoa (1)", href: "/collections?cat=cocoa" },
    ],
  },
  {
    title: "Company",
    links: [
      { label: "About Henley", href: "/about" },
      { label: "Our Terroir Story", href: "/story" },
      { label: "Refer a Friend (Earn 20%)", href: "/referral" },
      { label: "Contact Concierge", href: "/contact" },
    ],
  },
  {
    title: "Support",
    links: [
      { label: "FAQ & Guidance", href: "/faq" },
      { label: "Shipping & Delivery", href: "/shipping" },
      { label: "Track Your Order", href: "/track-order" },
    ],
  },
  {
    title: "Legal",
    links: [
      { label: "Privacy Policy", href: "/privacy" },
      { label: "Terms of Service", href: "/terms" },
    ],
  },
];

export default function Footer() {
  const [email, setEmail] = useState("");
  const [status, setStatus] = useState<"idle" | "submitting" | "success" | "error">("idle");
  const [feedback, setFeedback] = useState("");

  const handleSubscribe = async (e: React.FormEvent) => {
    e.preventDefault();
    const clean = email.trim();
    if (!clean || !/\S+@\S+\.\S+/.test(clean)) {
      setStatus("error");
      setFeedback("Please enter a valid email address.");
      return;
    }

    setStatus("submitting");
    setFeedback("");
    try {
      const res = await apiFetch<{ success: boolean; message: string }>("/api/newsletter", {
        method: "POST",
        body: JSON.stringify({ email: clean, source: "footer" }),
      });
      setStatus("success");
      setFeedback(res.message || "Thank you for subscribing.");
      setEmail("");
    } catch (err) {
      setStatus("error");
      setFeedback(err instanceof Error ? err.message : "Unable to subscribe right now.");
    }
  };

  return (
    <footer className="bg-sand border-t border-border">
      {/* ── Newsletter Block ───────────────────────────────── */}
      <div className="henley-container py-16 lg:py-20">
        <div className="max-w-xl mx-auto text-center mb-16 lg:mb-20">
          <p className="text-eyebrow text-gold mb-3">Join the Ritual</p>
          <h2 className="font-serif text-2xl lg:text-3xl text-charcoal mb-3">
            Stay in the Know
          </h2>
          <p className="text-sm text-charcoal/60 mb-6">
            Be the first to hear about new harvests, seasonal collections, and private allocations.
          </p>
          <form
            className="flex flex-col sm:flex-row gap-3 max-w-md mx-auto"
            onSubmit={handleSubscribe}
          >
            <input
              type="email"
              value={email}
              onChange={(e) => {
                setEmail(e.target.value);
                if (status !== "idle") setStatus("idle");
              }}
              placeholder="Your email address"
              required
              className="
                flex-1 h-12 px-5 text-sm font-sans
                bg-ivory border border-border rounded-full
                text-charcoal placeholder:text-charcoal/40
                focus:outline-none focus:border-maroon
                transition-colors
              "
            />
            <Button variant="primary" type="submit" disabled={status === "submitting"}>
              {status === "submitting" ? "Joining..." : "Subscribe"}
            </Button>
          </form>
          {feedback && (
            <p
              className={`mt-3 text-xs font-sans ${
                status === "success" ? "text-success font-medium" : "text-danger"
              }`}
            >
              {feedback}
            </p>
          )}
        </div>

        {/* ── Link Columns ─────────────────────────────────── */}
        <div className="grid grid-cols-2 lg:grid-cols-4 gap-8 lg:gap-12 pb-12 border-b border-border/60">
          {FOOTER_COLUMNS.map((col) => (
            <div key={col.title}>
              <h3 className="text-eyebrow text-charcoal mb-4">{col.title}</h3>
              <ul className="space-y-2.5">
                {col.links.map((link) => (
                  <li key={link.label}>
                    <a
                      href={link.href}
                      className="text-sm font-sans text-charcoal/60 hover:text-maroon transition-colors"
                    >
                      {link.label}
                    </a>
                  </li>
                ))}
              </ul>
            </div>
          ))}
        </div>

        {/* ── Bottom Row ───────────────────────────────────── */}
        <div className="pt-8 flex flex-col lg:flex-row items-center justify-between gap-6">
          <div className="flex items-center gap-3 text-xs font-sans text-charcoal/60">
            <span>Razorpay Secured · UPI · Cards · NetBanking · COD</span>
          </div>

          <Logo size="sm" />

          <p className="text-xs font-sans text-charcoal/50">
            © {new Date().getFullYear()} Henley Botanical Reserve. All rights reserved.
          </p>
        </div>
      </div>
    </footer>
  );
}
