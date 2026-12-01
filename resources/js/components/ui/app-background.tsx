/** Fixed decorative backdrop: dot grid, blurred brand/AI orbs and a light noise layer. */
function AppBackground() {
    return (
        <div aria-hidden className="pointer-events-none fixed inset-0 -z-10 overflow-hidden">
            <div className="absolute inset-0 bg-dots mask-radial" />
            <div
                className="absolute -top-40 -left-32 size-[520px] rounded-full blur-[120px]"
                style={{ background: 'var(--brand-from)', opacity: 'calc(var(--orb-opacity) * 0.35)' }}
            />
            <div
                className="absolute top-1/3 -right-40 size-[480px] rounded-full blur-[130px]"
                style={{ background: 'var(--ai-to)', opacity: 'calc(var(--orb-opacity) * 0.3)' }}
            />
            <div
                className="absolute -bottom-48 left-1/3 size-[420px] rounded-full blur-[140px]"
                style={{ background: 'var(--brand-teal)', opacity: 'calc(var(--orb-opacity) * 0.2)' }}
            />
            <div className="absolute inset-0 bg-noise" />
        </div>
    );
}

export { AppBackground };
