/* Roumdoul logo loaders (animation in globals.css, ".ll"). Shown while something saves, so a
 * second tap cannot send it again. */

function Mark() {
  return (
    <>
      <span className="logo-mask ll-ghost" />
      <span className="logo-mask ll-fill">
        <span className="ll-wave" />
        <span className="ll-wave" />
      </span>
      <span className="logo-mask ll-shine" />
    </>
  );
}

/** Big loader: the logo fills up like liquid inside a turning ring. */
export function LogoLoader({ size = 96, className = "" }: { size?: number; className?: string }) {
  return (
    <span className={`ll ${className}`} style={{ "--ll-size": `${size}px` } as React.CSSProperties} aria-hidden>
      <span className="ll-halo" />
      <span className="ll-ring" />
      <span className="ll-dot" />
      <span className="ll-mark">
        <Mark />
      </span>
    </span>
  );
}

/** Small loader for inside a button, in the button's text colour. */
export function LogoSpinner({ className = "" }: { className?: string }) {
  return (
    <span className={`ll-inline ${className}`} aria-hidden>
      <Mark />
    </span>
  );
}

/**
 * Covers its (relative) parent while busy: blocks every tap at once and, after a short
 * moment, shows the logo loader with a label.
 */
export function BusyCover({ label = "Saving...", rounded = "rounded-[inherit]" }: { label?: string; rounded?: string }) {
  return (
    <div
      role="status"
      aria-live="polite"
      className={`busy-cover absolute inset-0 z-20 flex flex-col items-center justify-center gap-3 bg-[color-mix(in_srgb,var(--surface)_78%,transparent)] backdrop-blur-[3px] ${rounded}`}
    >
      <LogoLoader size={104} />
      <span className="text-sm font-semibold text-[var(--muted)]">{label}</span>
    </div>
  );
}
