import React, { useEffect, useRef } from 'react';
import { Button } from '../core/Button.jsx';
import { Icon } from '../core/Icon.jsx';

export function SaveBar({ dirty = false, saving = false, hint, onSave, onDiscard, saveLabel = 'Save changes', children, className = '' }) {
  const barRef = useRef(null);
  // The page keeps room for this fixed bar, so tell it the bar's real height
  // whenever it changes: the room is --bw-savebar-live, read by .bw-page.
  useEffect(() => {
    const bar = barRef.current;
    const root = document.documentElement;
    if (!bar || typeof ResizeObserver === 'undefined') return undefined;
    const sync = () => root.style.setProperty('--bw-savebar-live', `${bar.offsetHeight}px`);
    const watcher = new ResizeObserver(sync);
    watcher.observe(bar);
    sync();
    return () => { watcher.disconnect(); root.style.removeProperty('--bw-savebar-live'); };
  }, []);
  const message = hint || (dirty ? 'You have unsaved changes.' : 'All changes saved.');
  return (
    <div ref={barRef} className={`bw-savebar ${className}`}>
      <p className="bw-savebar__hint" tabIndex={0}>
        <Icon name={dirty ? 'info' : 'circle-check'} size={16} color={dirty ? 'var(--bw-warning-deep)' : 'var(--bw-success-deep)'} />
        {message}
      </p>
      {children}
      {onDiscard ? <Button variant="link" onClick={onDiscard} disabled={!dirty}>Discard</Button> : null}
      <Button variant="primary" onClick={onSave} disabled={saving || !dirty}>{saving ? 'Saving…' : saveLabel}</Button>
    </div>
  );
}
