"use client";

import React, { useState } from "react";
import AuthCard from "./AuthCard";
import WhatsAppOTP from "./WhatsAppOTP";
import Button from "../Button";
import { registerWithEmail } from "@/utils/authService";

export default function RegisterPage() {
  const [useWhatsapp, setUseWhatsapp] = useState(false);

  const [fullName, setFullName] = useState("");
  const [email, setEmail] = useState("");
  const [phone, setPhone] = useState("");
  const [password, setPassword] = useState("");
  const [confirmPassword, setConfirmPassword] = useState("");
  const [termsAccepted, setTermsAccepted] = useState(false);

  const [errors, setErrors] = useState<{ [key: string]: string }>({});
  const [isSubmitting, setIsSubmitting] = useState(false);

  const handleEmailRegister = async (e: React.FormEvent) => {
    e.preventDefault();
    const newErrors: { [key: string]: string } = {};

    if (!fullName.trim() || fullName.trim().length < 2) {
      newErrors.fullName = "Full name is required.";
    }
    if (!email || !/\S+@\S+\.\S+/.test(email)) {
      newErrors.email = "Please enter a valid email address.";
    }
    if (!password || password.length < 8) {
      newErrors.password = "Password must be at least 8 characters.";
    }
    if (password !== confirmPassword) {
      newErrors.confirmPassword = "Passwords do not match.";
    }
    if (!termsAccepted) {
      newErrors.terms = "You must agree to the Terms of Service & Privacy Policy.";
    }

    if (Object.keys(newErrors).length > 0) {
      setErrors(newErrors);
      return;
    }

    setErrors({});
    setIsSubmitting(true);

    try {
      await registerWithEmail({
        name: fullName.trim(),
        email: email.trim(),
        password,
        phone: phone.trim() || undefined,
      });
      window.location.href = "/account";
    } catch (err) {
      setErrors({
        form: err instanceof Error ? err.message : "Unable to create account. Please try again.",
      });
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <AuthCard
      eyebrow="Join Henley"
      title="Create an Account"
      subtitle="Register to reserve seasonal first-flush tea harvests, track orders, and earn store credit."
      activeScreen="register"
      footer={
        <p className="text-charcoal/60">
          Already have an account?{" "}
          <a href="/login" className="text-maroon font-semibold hover:underline">
            Log in
          </a>
        </p>
      }
    >
      {useWhatsapp ? (
        <WhatsAppOTP
          mode="register"
          onSuccess={() => {
            window.location.href = "/account";
          }}
        />
      ) : (
        <form onSubmit={handleEmailRegister} className="space-y-3">
          {errors.form && (
            <div className="p-3 rounded-lg bg-danger/10 border border-danger/30 text-xs font-sans text-danger">
              {errors.form}
            </div>
          )}

          <div className="space-y-1">
            <label className="block text-xs font-sans font-medium uppercase tracking-[0.08em] text-charcoal/70">
              Full Name
            </label>
            <input
              type="text"
              value={fullName}
              onChange={(e) => {
                setFullName(e.target.value);
                setErrors((prev) => ({ ...prev, fullName: "", form: "" }));
              }}
              placeholder="Your full name"
              className="w-full px-3.5 py-2.5 text-xs font-sans rounded-lg border border-border bg-white text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
            />
            {errors.fullName && <p className="text-[11px] font-sans text-danger">{errors.fullName}</p>}
          </div>

          <div className="space-y-1">
            <label className="block text-xs font-sans font-medium uppercase tracking-[0.08em] text-charcoal/70">
              Email Address
            </label>
            <input
              type="email"
              value={email}
              onChange={(e) => {
                setEmail(e.target.value);
                setErrors((prev) => ({ ...prev, email: "", form: "" }));
              }}
              placeholder="name@example.com"
              className="w-full px-3.5 py-2.5 text-xs font-sans rounded-lg border border-border bg-white text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
            />
            {errors.email && <p className="text-[11px] font-sans text-danger">{errors.email}</p>}
          </div>

          <div className="space-y-1">
            <label className="block text-xs font-sans font-medium uppercase tracking-[0.08em] text-charcoal/70">
              Mobile Number (Optional)
            </label>
            <input
              type="tel"
              value={phone}
              onChange={(e) => setPhone(e.target.value)}
              placeholder="+91 98XXXXXXXX"
              className="w-full px-3.5 py-2.5 text-xs font-sans rounded-lg border border-border bg-white text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
            />
          </div>

          <div className="space-y-1">
            <label className="block text-xs font-sans font-medium uppercase tracking-[0.08em] text-charcoal/70">
              Password
            </label>
            <input
              type="password"
              value={password}
              onChange={(e) => {
                setPassword(e.target.value);
                setErrors((prev) => ({ ...prev, password: "", form: "" }));
              }}
              placeholder="Min 8 characters"
              className="w-full px-3.5 py-2.5 text-xs font-sans rounded-lg border border-border bg-white text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
            />
            {errors.password && <p className="text-[11px] font-sans text-danger">{errors.password}</p>}
          </div>

          <div className="space-y-1">
            <label className="block text-xs font-sans font-medium uppercase tracking-[0.08em] text-charcoal/70">
              Confirm Password
            </label>
            <input
              type="password"
              value={confirmPassword}
              onChange={(e) => {
                setConfirmPassword(e.target.value);
                setErrors((prev) => ({ ...prev, confirmPassword: "", form: "" }));
              }}
              placeholder="Re-enter password"
              className="w-full px-3.5 py-2.5 text-xs font-sans rounded-lg border border-border bg-white text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
            />
            {errors.confirmPassword && (
              <p className="text-[11px] font-sans text-danger">{errors.confirmPassword}</p>
            )}
          </div>

          <div className="space-y-1 pt-1">
            <label className="flex items-start gap-2.5 cursor-pointer text-xs font-sans text-charcoal/70 leading-normal">
              <input
                type="checkbox"
                checked={termsAccepted}
                onChange={(e) => {
                  setTermsAccepted(e.target.checked);
                  setErrors((prev) => ({ ...prev, terms: "" }));
                }}
                className="mt-0.5 rounded-xs border-border text-maroon focus:ring-maroon cursor-pointer"
              />
              <span>
                I agree to the{" "}
                <a href="/terms" className="text-maroon hover:underline font-medium">
                  Terms of Service
                </a>{" "}
                and{" "}
                <a href="/privacy" className="text-maroon hover:underline font-medium">
                  Privacy Policy
                </a>
                .
              </span>
            </label>
            {errors.terms && <p className="text-[11px] font-sans text-danger">{errors.terms}</p>}
          </div>

          <Button
            type="submit"
            variant="primary"
            className="w-full !h-12 !text-xs !tracking-wider !mt-2"
            disabled={isSubmitting}
          >
            {isSubmitting ? "Creating Account..." : "Create Account →"}
          </Button>
        </form>
      )}

      <div className="relative my-4">
        <div className="absolute inset-0 flex items-center">
          <div className="w-full border-t border-border/80" />
        </div>
        <div className="relative flex justify-center text-[10px] uppercase font-sans tracking-wider">
          <span className="bg-sand/60 px-2 text-charcoal/40">or</span>
        </div>
      </div>

      <button
        type="button"
        onClick={() => setUseWhatsapp((prev) => !prev)}
        className="w-full text-center text-xs font-sans text-charcoal/70 hover:text-maroon transition-colors py-2 cursor-pointer"
      >
        <span className="underline underline-offset-2">
          {useWhatsapp ? "Sign up with email & password instead" : "Sign up with WhatsApp OTP instead"}
        </span>
      </button>
    </AuthCard>
  );
}
