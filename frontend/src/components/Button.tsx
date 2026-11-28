"use client";

import { createContext, useContext, useRef, useState, type ButtonHTMLAttributes, type FormEvent, type FormHTMLAttributes, type MouseEvent, type ReactNode } from "react";
import { BusyLabel } from "./loading";

type ButtonProps = Omit<ButtonHTMLAttributes<HTMLButtonElement>, "onClick"> & {
  /** Busy state controlled by the caller (for example a form's "submitting" flag). */
  busy?: boolean;
  /** Label shown next to the spinner while busy, such as "Saving…". Defaults to the normal label. */
  busyText?: ReactNode;
  /** When this returns a promise, the button is busy until it settles. */
  onClick?: (event: MouseEvent<HTMLButtonElement>) => unknown;
};

/**
 * A button with a busy state. While busy it is disabled (no double submits), shows the circular spinner and,
 * if busyText is given, swaps its label. It is busy when the caller says so (busy) or while the promise
 * returned by onClick is pending. Styling stays with the caller's className (.btn, .primary, ...).
 */
export function Button({ busy, busyText, disabled, onClick, children, ...rest }: ButtonProps) {
  const [running, setRunning] = useState(false);
  const runningRef = useRef(false);
  const active = Boolean(busy) || running;

  function handleClick(event: MouseEvent<HTMLButtonElement>) {
    if (active || runningRef.current) return;
    const result = onClick?.(event);
    if (result && typeof (result as PromiseLike<unknown>).then === "function") {
      runningRef.current = true;
      setRunning(true);
      const done = () => {
        runningRef.current = false;
        setRunning(false);
      };
      // Rejections still surface as before (the handlers were previously called with `void`).
      void Promise.resolve(result).finally(done);
    }
  }

  return (
    <button {...rest} disabled={disabled || active} aria-busy={active || undefined} onClick={onClick ? handleClick : undefined}>
      <BusyLabel busy={active} busyText={busyText}>{children}</BusyLabel>
    </button>
  );
}

const FormBusy = createContext(false);

type FormProps = Omit<FormHTMLAttributes<HTMLFormElement>, "onSubmit"> & {
  /** When this returns a promise, the form is busy until it settles. */
  onSubmit: (event: FormEvent<HTMLFormElement>) => unknown;
};

/** A form that knows when its async submit handler is running, so its SubmitButton can show the spinner. */
export function Form({ onSubmit, children, ...rest }: FormProps) {
  const [pending, setPending] = useState(false);
  const pendingRef = useRef(false);

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    if (pendingRef.current) {
      event.preventDefault();
      return;
    }
    const result = onSubmit(event);
    if (result && typeof (result as PromiseLike<unknown>).then === "function") {
      pendingRef.current = true;
      setPending(true);
      void Promise.resolve(result).finally(() => {
        pendingRef.current = false;
        setPending(false);
      });
    }
  }

  return (
    <form {...rest} onSubmit={handleSubmit}>
      <FormBusy.Provider value={pending}>{children}</FormBusy.Provider>
    </form>
  );
}

/** The submit button of a Form: busy (spinner, disabled) while the form's submit handler runs. */
export function SubmitButton({ busy, ...rest }: Omit<ButtonProps, "type" | "onClick">) {
  const pending = useContext(FormBusy);
  return <Button {...rest} type="submit" busy={Boolean(busy) || pending} />;
}
