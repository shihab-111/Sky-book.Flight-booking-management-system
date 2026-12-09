import React, { useState } from 'react';
import { X } from 'lucide-react';
import { User } from '../types/skybook';
import { FIXED_ADMIN_EMAIL } from '../data/seedData';

interface AuthModalProps {
  isOpen: boolean;
  onClose: () => void;
  currentUser: User | null;
  users: User[];
  onLogin: (user: User) => void;
  onRegister: (user: {
    full_name: string;
    email: string;
    phone: string;
    password: string;
  }) => User;
  onLogout: () => void;
  adminOnly?: boolean;
}

export function AuthModal({
  isOpen,
  onClose,
  currentUser,
  users,
  onLogin,
  onRegister,
  onLogout,
  adminOnly = false,
}: AuthModalProps) {
  const [mode, setMode] = useState<'login' | 'register'>('login');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [fullName, setFullName] = useState('');
  const [phone, setPhone] = useState('');
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  if (!isOpen) return null;

  const activeMode = adminOnly ? 'login' : mode;

  const handleLoginSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    setNotice('');
    const normalizedEmail = email.trim().toLowerCase();
    const matched = users.find((u) => u.email.toLowerCase() === normalizedEmail);
    if (!matched || matched.password_hash !== password) {
      setError(
        adminOnly
          ? 'Invalid administrator email or password.'
          : 'Invalid email or password. New customers must register first.'
      );
      return;
    }
    if (adminOnly && (matched.role !== 'admin' || matched.email.toLowerCase() !== FIXED_ADMIN_EMAIL)) {
      setError('Only the fixed administrator account can sign in here.');
      return;
    }
    setPassword('');
    onLogin(matched);
    onClose();
  };

  const handleRegisterSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    setNotice('');
    const normalizedEmail = email.trim().toLowerCase();
    if (!fullName.trim() || !normalizedEmail || !phone.trim() || password.length < 6) {
      setError('Please enter your full name, email, phone, and a password (at least 6 characters).');
      return;
    }
    if (normalizedEmail === FIXED_ADMIN_EMAIL) {
      setError('This email is reserved for the fixed administrator account.');
      return;
    }
    if (users.some((u) => u.email.toLowerCase() === normalizedEmail)) {
      setError('An account with this email already exists. Please sign in.');
      return;
    }
    onRegister({
      full_name: fullName.trim(),
      email: normalizedEmail,
      phone: phone.trim(),
      password,
    });
    setFullName('');
    setPhone('');
    setPassword('');
    setEmail(normalizedEmail);
    setMode('login');
    setNotice('Account created! Now sign in with your email and password to book seats.');
  };

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/45 p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="auth-modal-title"
    >
      <div className="w-full max-w-md bg-white border border-slate-200 rounded-xl overflow-hidden">
        <div className="flex items-center justify-between px-6 py-4 border-b border-slate-200">
          <h2 id="auth-modal-title" className="font-display text-lg font-bold text-slate-900">
            {currentUser
              ? 'Account & Session'
              : adminOnly
              ? 'Administrator Sign In'
              : activeMode === 'login'
              ? 'Sign in to SkyBook'
              : 'Create Customer Account'}
          </h2>
          <button
            type="button"
            onClick={onClose}
            className="w-9 h-9 inline-flex items-center justify-center rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-100 cursor-pointer"
            aria-label="Close modal"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        <div className="p-6">
          {currentUser && (!adminOnly || currentUser.role === 'admin') ? (
            <div className="space-y-6">
              <div className="space-y-1">
                <p className="text-xs font-medium text-slate-500">Signed in as</p>
                <p className="text-lg font-bold text-slate-900">{currentUser.full_name}</p>
                <div className="flex flex-wrap items-center gap-2 text-sm text-slate-600">
                  <span>{currentUser.email}</span>
                  <span aria-hidden="true">·</span>
                  <span>{currentUser.phone}</span>
                  <span aria-hidden="true">·</span>
                  <span className="font-medium text-slate-900 capitalize">{currentUser.role}</span>
                </div>
              </div>

              <div className="pt-4 border-t border-slate-200 flex items-center justify-end gap-3">
                <button
                  type="button"
                  onClick={onClose}
                  className="px-4 py-2 text-sm font-medium text-slate-700 border border-slate-200 rounded-lg hover:bg-slate-50 cursor-pointer"
                >
                  Close
                </button>
                <button
                  type="button"
                  onClick={() => {
                    onLogout();
                    setEmail('');
                    setPassword('');
                    setError('');
                    setNotice('');
                    onClose();
                  }}
                  className="px-4 py-2 text-sm font-semibold text-red-700 border border-red-200 rounded-lg hover:bg-red-50 cursor-pointer"
                >
                  Sign Out
                </button>
              </div>
            </div>
          ) : currentUser && adminOnly ? (
            <div className="space-y-5">
              <p className="text-sm text-slate-600">
                You are currently signed in as customer <span className="font-semibold text-slate-900">{currentUser.email}</span>. Sign out first to sign in with the fixed administrator account.
              </p>
              <div className="flex items-center justify-end gap-3">
                <button
                  type="button"
                  onClick={onClose}
                  className="px-4 py-2 text-sm font-medium text-slate-700 border border-slate-200 rounded-lg hover:bg-slate-50 cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="button"
                  onClick={() => {
                    onLogout();
                    setEmail('');
                    setPassword('');
                    setError('');
                    setNotice('');
                  }}
                  className="px-4 py-2 text-sm font-semibold text-white bg-[#1D4ED8] hover:bg-[#1E40AF] rounded-lg cursor-pointer"
                >
                  Sign Out &amp; Continue
                </button>
              </div>
            </div>
          ) : (
            <div className="space-y-5">
              {/* Segmented mode selector (hidden for Admin login) */}
              {!adminOnly && (
                <div className="grid grid-cols-2 gap-1 p-1 bg-slate-100 rounded-lg">
                  <button
                    type="button"
                    onClick={() => {
                      setMode('login');
                      setError('');
                    }}
                    className={`py-2 text-sm font-medium rounded-md transition-colors cursor-pointer ${
                      activeMode === 'login' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'
                    }`}
                  >
                    Sign In
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      setMode('register');
                      setError('');
                      setNotice('');
                    }}
                    className={`py-2 text-sm font-medium rounded-md transition-colors cursor-pointer ${
                      activeMode === 'register' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'
                    }`}
                  >
                    Register First
                  </button>
                </div>
              )}

              {adminOnly && (
                <p className="text-xs text-slate-600">
                  Sign in with the fixed administrator email and password.
                </p>
              )}

              {notice && (
                <div className="px-3.5 py-2.5 rounded-lg border border-emerald-200 bg-emerald-50 text-sm text-emerald-800">
                  {notice}
                </div>
              )}

              {error && (
                <div className="px-3.5 py-2.5 rounded-lg border border-red-200 bg-red-50 text-sm text-red-700">
                  {error}
                </div>
              )}

              {activeMode === 'login' ? (
                <form onSubmit={handleLoginSubmit} className="space-y-4">
                  <div className="space-y-1.5">
                    <label htmlFor="auth-email" className="block text-xs font-medium text-slate-600">
                      Email Address
                    </label>
                    <input
                      id="auth-email"
                      type="email"
                      required
                      value={email}
                      onChange={(e) => setEmail(e.target.value)}
                      className="w-full h-11 px-3.5 rounded-lg border border-slate-200 text-sm text-slate-900 focus:outline-none focus:border-[#1D4ED8]"
                      placeholder="you@example.com"
                    />
                  </div>

                  <div className="space-y-1.5">
                    <label htmlFor="auth-password" className="block text-xs font-medium text-slate-600">
                      Password
                    </label>
                    <input
                      id="auth-password"
                      type="password"
                      required
                      value={password}
                      onChange={(e) => setPassword(e.target.value)}
                      className="w-full h-11 px-3.5 rounded-lg border border-slate-200 text-sm text-slate-900 focus:outline-none focus:border-[#1D4ED8]"
                    />
                  </div>

                  <button
                    type="submit"
                    className="w-full py-2.5 px-4 rounded-lg bg-[#1D4ED8] hover:bg-[#1E40AF] text-white text-sm font-semibold transition-colors cursor-pointer"
                  >
                    Sign In
                  </button>

                  {!adminOnly && (
                    <p className="text-xs text-slate-500 text-center">
                      New customer?{' '}
                      <button
                        type="button"
                        onClick={() => {
                          setMode('register');
                          setError('');
                          setNotice('');
                        }}
                        className="font-semibold text-[#1D4ED8] hover:underline cursor-pointer"
                      >
                        Register first
                      </button>{' '}
                      before booking a seat.
                    </p>
                  )}
                </form>
              ) : (
                <form onSubmit={handleRegisterSubmit} className="space-y-4">
                  <div className="space-y-1.5">
                    <label htmlFor="reg-name" className="block text-xs font-medium text-slate-600">
                      Full Name
                    </label>
                    <input
                      id="reg-name"
                      type="text"
                      required
                      value={fullName}
                      onChange={(e) => setFullName(e.target.value)}
                      className="w-full h-11 px-3.5 rounded-lg border border-slate-200 text-sm text-slate-900 focus:outline-none focus:border-[#1D4ED8]"
                      placeholder="MD Shihab Ahmmed"
                    />
                  </div>

                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div className="space-y-1.5">
                      <label htmlFor="reg-email" className="block text-xs font-medium text-slate-600">
                        Email
                      </label>
                      <input
                        id="reg-email"
                        type="email"
                        required
                        value={email}
                        onChange={(e) => setEmail(e.target.value)}
                        className="w-full h-11 px-3.5 rounded-lg border border-slate-200 text-sm text-slate-900 focus:outline-none focus:border-[#1D4ED8]"
                        placeholder="you@example.com"
                      />
                    </div>
                    <div className="space-y-1.5">
                      <label htmlFor="reg-phone" className="block text-xs font-medium text-slate-600">
                        Phone
                      </label>
                      <input
                        id="reg-phone"
                        type="tel"
                        required
                        value={phone}
                        onChange={(e) => setPhone(e.target.value)}
                        className="w-full h-11 px-3.5 rounded-lg border border-slate-200 text-sm text-slate-900 focus:outline-none focus:border-[#1D4ED8]"
                        placeholder="+880 17XX-XXXXXX"
                      />
                    </div>
                  </div>

                  <div className="space-y-1.5">
                    <label htmlFor="reg-pass" className="block text-xs font-medium text-slate-600">
                      Password (min 6 characters)
                    </label>
                    <input
                      id="reg-pass"
                      type="password"
                      required
                      minLength={6}
                      value={password}
                      onChange={(e) => setPassword(e.target.value)}
                      className="w-full h-11 px-3.5 rounded-lg border border-slate-200 text-sm text-slate-900 focus:outline-none focus:border-[#1D4ED8]"
                    />
                  </div>

                  <button
                    type="submit"
                    className="w-full py-2.5 px-4 rounded-lg bg-[#1D4ED8] hover:bg-[#1E40AF] text-white text-sm font-semibold transition-colors cursor-pointer"
                  >
                    Create Customer Account
                  </button>
                </form>
              )}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
