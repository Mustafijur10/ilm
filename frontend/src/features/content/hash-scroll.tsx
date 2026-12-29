"use client";

import { useEffect } from "react";

/** The browser looks for "#faq" before these parts have arrived, so look again. */
export function HashScroll() {
  useEffect(() => {
    const id = decodeURIComponent(window.location.hash.slice(1));
    if (id) document.getElementById(id)?.scrollIntoView();
  }, []);
  return null;
}
