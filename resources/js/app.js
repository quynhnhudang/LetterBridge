// htmx powers the small live updates (the document status) without a
// JavaScript framework. Pages still work without it.
import htmx from 'htmx.org';

// Letterbridge never puts JavaScript in HTML attributes or swapped-in
// fragments, so htmx's features that run such code stay switched off.
htmx.config.allowEval = false;
htmx.config.allowScriptTags = false;
