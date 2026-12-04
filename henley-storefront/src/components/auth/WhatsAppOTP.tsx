"use client";

import React, { useState, useEffect, useRef } from "react";
import Button from "../Button";
import { sendWhatsappOtp, verifyWhatsappOtp, AuthUser } from "@/utils/authService";

export interface WhatsAppOTPProps {
  mode: "login" | "register";
  onSuccess?: (user: AuthUser) => void;
}

const COUNTRY_CODES = [
  { code: "+91", flag: "🇮🇳", country: "India" },
  { code: "+1", flag: "🇺🇸", country: "US/CA" },
  { code: "+44", flag: "🇬🇧", country: "UK" },
  { code: "+971", flag: "🇦🇪", country: "UAE" },
  { code: "+61", flag: "🇦🇺", country: "AU" },
  { code: "+65", flag: "🇸🇬", country: "SG" },
  { code: "+49", flag: "🇩🇪", country: "DE" },
  { code: "+33", flag: "🇫🇷", country: "FR" },
];

export default function WhatsAppOTP({ mode, onSuccess }: WhatsAppOTPProps) {
  const [step, setStep] = useState<"phone" | "otp" | "verified">("phone");

  const [fullName, setFullName] = useState("");
  const [countryCode, setCountryCode] = useState("+91");
  const [phone, setPhone] = useState("");
  const [termsAccepted, setTermsAccepted] = useState(false);

  const [otpDigits, setOtpDigits] = useState<string[]>(["", "", "", "", "", ""]);
  const otpInputRefs = useRef<(HTMLInputElement | null)[]>([]);

  const [errors, setErrors] = useState<{ [key: string]: string }>({});
  const [isSubmitting, setIsSubmitting] = useState(false);

  const [countdown, setCountdown] = useState(30);
  const [canResend, setCanResend] = useState(false);

  useEffect(() => {
    let timer: NodeJS.Timeout;
    if (step === "otp" && countdown > 0) {
      timer = setInterval(() => {
        setCountdown((prev) => {
          if (prev <= 1) {
            setCanResend(true);
            return 0;
          }
          return prev - 1;
        });
      }, 1000);
    }
    return () => clearInterval(timer);
  }, [step, countdown]);

  const fullPhone = `${countryCode}${phone.replace(/\D/g, "")}`;

  const handleSendCode = async (e: React.FormEvent) => {
    e.preventDefault();
    const newErrors: { [key: string]: string } = {};

    if (mode === "register" && !fullName.trim()) {
      newErrors.fullName = "Full name is required.";
    }

    const cleanPhone = phone.replace(/\D/g, "");
    if (!cleanPhone || cleanPhone.length < 7) {
      newErrors.phone = "Please enter a valid mobile phone number.";
    }

    if (mode === "register" && !termsAccepted) {
      newErrors.terms = "You must agree to the Terms of Service & Privacy Policy.";
    }

    if (Object.keys(newErrors).length > 0) {
      setErrors(newErrors);
      return;
    }

    setErrors({});
    setIsSubmitting(true);

    try {
      await sendWhatsappOtp(fullPhone, mode, fullName.trim() || undefined);
      setStep("otp");
      setCountdown(30);
      setCanResend(false);
      setOtpDigits(["", "", "", "", "", ""]);
      setTimeout(() => otpInputRefs.current[0]?.focus(), 100);
    } catch (err) {
      setErrors({
        phone: err instanceof Error ? err.message : "Failed to dispatch verification code.",
      });
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleOtpChange = (index: number, value: string) => {
    if (value.length > 1) {
      const digits = value.replace(/\D/g, "").slice(0, 6).split("");
      const newDigits = [...otpDigits];
      digits.forEach((d, i) => {
        if (i < 6) newDigits[i] = d;
      });
      setOtpDigits(newDigits);
      const nextFocus = Math.min(digits.length, 5);
      otpInputRefs.current[nextFocus]?.focus();
      return;
    }

    const newDigits = [...otpDigits];
    newDigits[index] = value.replace(/\D/g, "");
    setOtpDigits(newDigits);
    setErrors((prev) => ({ ...prev, otp: "" }));

    if (value && index < 5) {
      otpInputRefs.current[index + 1]?.focus();
    }
  };

  const handleKeyDown = (index: number, e: React.KeyboardEvent<HTMLInputElement>) => {
    if (e.key === "Backspace" && !otpDigits[index] && index > 0) {
      otpInputRefs.current[index - 1]?.focus();
    }
  };

  const handleResend = async () => {
    if (!canResend) return;
    setCountdown(30);
    setCanResend(false);
    setErrors((prev) => ({ ...prev, otp: "" }));
    setOtpDigits(["", "", "", "", "", ""]);
    try {
      await sendWhatsappOtp(fullPhone, mode, fullName.trim() || undefined);
      otpInputRefs.current[0]?.focus();
    } catch (err) {
      setErrors({ otp: err instanceof Error ? err.message : "Unable to resend code." });
    }
  };

  const handleVerifyOtp = async (e: React.FormEvent) => {
    e.preventDefault();
    const enteredCode = otpDigits.join("");

    if (enteredCode.length < 6) {
      setErrors({ otp: "Please enter the full 6-digit verification code." });
      return;
    }

    setIsSubmitting(true);
    setErrors({});
    try {
      const user = await verifyWhatsappOtp(fullPhone, enteredCode, fullName.trim() || undefined);
      setStep("verified");
      if (onSuccess) {
        onSuccess(user);
      }
    } catch (err) {
      setErrors({
        otp: err instanceof Error ? err.message : "Invalid or expired verification code.",
      });
    } finally {
      setIsSubmitting(false);
    }
  };

  const formattedCountdown = `00:${countdown < 10 ? `0${countdown}` : countdown}`;

  if (step === "verified") {
    return (
      <div className="text-center py-6 space-y-4 animate-fade-in">
        <div className="w-14 h-14 mx-auto rounded-full bg-success/15 text-success flex items-center justify-center border border-success/30">
          <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round">
            <polyline points="20 6 9 17 4 12" />
          </svg>
        </div>
        <div className="space-y-1">
          <h3 className="font-serif text-xl text-charcoal">
            {mode === "login" ? "Welcome Back" : "Account Created"}
          </h3>
          <p className="text-xs font-sans text-charcoal/60 max-w-xs mx-auto">
            You have signed in with {countryCode} {phone}.
          </p>
        </div>
        <Button
          variant="primary"
          className="w-full !mt-6"
          onClick={() => (window.location.href = "/account")}
        >
          Go to Account →
        </Button>
      </div>
    );
  }

  if (step === "otp") {
    return (
      <form onSubmit={handleVerifyOtp} className="space-y-5">
        <div className="p-3.5 bg-[#25D366]/10 border border-[#25D366]/30 rounded-xl flex items-start gap-3">
          <div className="w-8 h-8 rounded-full bg-[#25D366] text-white flex items-center justify-center flex-shrink-0 shadow-xs">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
              <path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.816 9.816 0 0012.04 2z" />
            </svg>
          </div>
          <div className="space-y-0.5 min-w-0">
            <p className="text-xs font-sans font-medium text-charcoal">
              Verification code dispatched
            </p>
            <p className="text-[11px] font-sans text-charcoal/60 truncate">
              Sent to <span className="font-semibold text-charcoal">{countryCode} {phone}</span>
            </p>
          </div>
        </div>

        <div className="space-y-2">
          <label className="block text-center text-xs font-sans font-medium uppercase tracking-[0.1em] text-charcoal/70">
            Enter 6-Digit Code
          </label>

          <div className="flex items-center justify-between gap-2 sm:gap-2.5">
            {otpDigits.map((digit, idx) => (
              <input
                key={idx}
                ref={(el) => {
                  otpInputRefs.current[idx] = el;
                }}
                type="text"
                inputMode="numeric"
                pattern="[0-9]*"
                maxLength={1}
                value={digit}
                onChange={(e) => handleOtpChange(idx, e.target.value)}
                onKeyDown={(e) => handleKeyDown(idx, e)}
                className={`
                  w-11 h-13 sm:w-12 sm:h-14 text-center text-xl font-mono font-semibold rounded-lg border
                  bg-white text-charcoal transition-all focus:outline-none
                  ${
                    errors.otp
                      ? "border-error text-error bg-error/5 focus:border-error focus:ring-1 focus:ring-error"
                      : digit
                      ? "border-maroon ring-1 ring-maroon/30 shadow-xs"
                      : "border-border focus:border-maroon focus:ring-2 focus:ring-maroon/20"
                  }
                `}
                aria-label={`Digit ${idx + 1}`}
              />
            ))}
          </div>

          {errors.otp && (
            <p className="text-center text-xs font-sans text-error pt-1">
              {errors.otp}
            </p>
          )}
        </div>

        <div className="flex items-center justify-between text-xs font-sans pt-1">
          <button
            type="button"
            onClick={() => setStep("phone")}
            className="text-charcoal/60 hover:text-maroon transition-colors underline cursor-pointer"
          >
            ← Change number
          </button>

          {canResend ? (
            <button
              type="button"
              onClick={handleResend}
              className="text-maroon font-medium hover:underline cursor-pointer"
            >
              Resend code
            </button>
          ) : (
            <span className="text-charcoal/45 font-mono">
              Resend in {formattedCountdown}
            </span>
          )}
        </div>

        <Button
          type="submit"
          variant="primary"
          className="w-full !h-12 !text-xs !tracking-wider"
          disabled={isSubmitting}
        >
          {isSubmitting
            ? "Verifying code..."
            : mode === "login"
            ? "Verify & Log In →"
            : "Verify & Create Account →"}
        </Button>
      </form>
    );
  }

  return (
    <form onSubmit={handleSendCode} className="space-y-4">
      {mode === "register" && (
        <div className="space-y-1.5">
          <label className="block text-xs font-sans font-semibold uppercase tracking-[0.1em] text-charcoal/70">
            Full Name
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
          {errors.fullName && <p className="text-[11px] font-sans text-error">{errors.fullName}</p>}
        </div>
      )}

      <div className="space-y-1.5">
        <label className="block text-xs font-sans font-semibold uppercase tracking-[0.1em] text-charcoal/70">
          WhatsApp Phone Number
        </label>
        <div className="flex gap-2">
          <select
            value={countryCode}
            onChange={(e) => setCountryCode(e.target.value)}
            aria-label="Country calling code"
            className="w-24 sm:w-28 px-2.5 py-2.5 text-xs font-sans rounded-lg border border-border bg-white text-charcoal focus:outline-none focus:border-maroon cursor-pointer"
          >
            {COUNTRY_CODES.map((c) => (
              <option key={c.code} value={c.code}>
                {c.flag} {c.code} ({c.country})
              </option>
            ))}
          </select>

          <input
            type="tel"
            value={phone}
            onChange={(e) => {
              setPhone(e.target.value);
              setErrors((prev) => ({ ...prev, phone: "" }));
            }}
            placeholder="98XXXXXXXX"
            className="flex-1 px-3.5 py-2.5 text-xs font-sans rounded-lg border border-border bg-white text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
          />
        </div>
        {errors.phone && <p className="text-[11px] font-sans text-error">{errors.phone}</p>}
      </div>

      {mode === "register" && (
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
          {errors.terms && <p className="text-[11px] font-sans text-error">{errors.terms}</p>}
        </div>
      )}

      <Button
        type="submit"
        variant="primary"
        className="w-full !h-12 !text-xs !tracking-wider"
        disabled={isSubmitting}
      >
        {isSubmitting ? "Dispatching code..." : "Send Code via WhatsApp"}
      </Button>
    </form>
  );
}
