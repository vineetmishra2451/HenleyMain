"use client";

import React, { useState, useEffect } from "react";
import AuthCard from "./AuthCard";
import WhatsAppOTP from "./WhatsAppOTP";
import Button from "../Button";
import AccountDashboard from "../AccountDashboard";
import {
  getAuthenticatedUser,
  fetchCurrentUser,
  loginWithEmail,
  AuthUser,
} from "@/utils/authService";

export interface LoginPageProps {
  onLoginSuccess?: (user: AuthUser) => void;
}

export default function LoginPage({ onLoginSuccess }: LoginPageProps = {}) {
  const [currentUser, setCurrentUser] = useState<AuthUser | null>(null);
  const [showEmailAuth, setShowEmailAuth] = useState(true);
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [errors, setErrors] = useState<{ [key: string]: string }>({});
  const [isSubmitting, setIsSubmitting] = useState(false);

  useEffect(() => {
    const cached = getAuthenticatedUser();
    if (cached) {
      setCurrentUser(cached);
      fetchCurrentUser().then((fresh) => {
        setCurrentUser(fresh);
      });
    }

    const handleAuthChange = (e: Event) => {
      const custom = e as CustomEvent<AuthUser | null>;
      setCurrentUser(custom.detail);
    };
    window.addEventListener("henley-auth-changed", handleAuthChange);
    return () => window.removeEventListener("henley-auth-changed", handleAuthChange);
  }, []);

  const handleAuthComplete = (user: AuthUser) => {
    setCurrentUser(user);
    if (onLoginSuccess) {
      onLoginSuccess(user);
    }
  };

  const handleEmailLogin = async (e: React.FormEvent) => {
    e.preventDefault();
    const newErrors: { [key: string]: string } = {};

    if (!email || !/\S+@\S+\.\S+/.test(email)) {
      newErrors.email = "Please enter a valid email address.";
    }
    if (!password || password.length < 6) {
      newErrors.password = "Password must be at least 6 characters.";
    }

    if (Object.keys(newErrors).length > 0) {
      setErrors(newErrors);
      return;
    }

    setErrors({});
    setIsSubmitting(true);

    try {
      const user = await loginWithEmail(email.trim(), password);
      handleAuthComplete(user);
    } catch (err) {
      setErrors({
        form: err instanceof Error ? err.message : "Unable to sign in. Please check your credentials.",
      });
    } finally {
      setIsSubmitting(false);
    }
  };

  if (currentUser) {
    return <AccountDashboard user={currentUser} onLogout={() => setCurrentUser(null)} />;
  }

  return (
    <AuthCard
      eyebrow="Apothecary Sign In"
      title="Access Your Ritual"
      subtitle="Sign in to track orders, manage delivery addresses, and access your store credit wallet."
      activeScreen="login"
      footer={
        <p className="text-charcoal/60">
          New to Henley?{" "}
          <a href="/register" className="text-maroon font-semibold hover:underline">
            Create an account
          </a>
        </p>
      }
    >
      {/* ── Primary Sign-In Path: Email & Password ── */}
      {showEmailAuth ? (
        <form onSubmit={handleEmailLogin} className="space-y-3.5">
          {errors.form && (
            <div className="p-3 rounded-lg bg-danger/10 border border-danger/30 text-xs font-sans text-danger">
              {errors.form}
            </div>
          )}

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
            <div className="flex items-center justify-between">
              <label className="block text-xs font-sans font-medium uppercase tracking-[0.08em] text-charcoal/70">
                Password
              </label>
              <a
                href="/forgot-password"
                className="text-[11px] font-sans text-maroon hover:underline"
              >
                Forgot password?
              </a>
            </div>
            <input
              type="password"
              value={password}
              onChange={(e) => {
                setPassword(e.target.value);
                setErrors((prev) => ({ ...prev, password: "", form: "" }));
              }}
              placeholder="Enter your password"
              className="w-full px-3.5 py-2.5 text-xs font-sans rounded-lg border border-border bg-white text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
            />
            {errors.password && <p className="text-[11px] font-sans text-danger">{errors.password}</p>}
          </div>

          <Button
            type="submit"
            variant="primary"
            className="w-full !h-12 !text-xs !tracking-wider"
            disabled={isSubmitting}
          >
            {isSubmitting ? "Signing In..." : "Sign In →"}
          </Button>
        </form>
      ) : (
        <WhatsAppOTP mode="login" onSuccess={handleAuthComplete} />
      )}

      {/* ── Divider ── */}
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
        onClick={() => setShowEmailAuth((prev) => !prev)}
        className="w-full text-center text-xs font-sans text-charcoal/70 hover:text-maroon transition-colors py-2 flex items-center justify-center gap-1.5 cursor-pointer"
      >
        <span className="underline underline-offset-2">
          {showEmailAuth ? "Sign in with WhatsApp OTP instead" : "Sign in with email & password instead"}
        </span>
      </button>
    </AuthCard>
  );
}
