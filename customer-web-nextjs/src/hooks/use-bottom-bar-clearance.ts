"use client";

import { useCallback } from "react";

export function useBottomBarClearance(variable: string) {
  return useCallback((element: HTMLDivElement | null) => {
    if (!element) return;

    const root = document.documentElement;
    const updateClearance = () => {
      const clearance = Math.ceil(window.innerHeight - element.getBoundingClientRect().top + 12);
      root.style.setProperty(variable, `${clearance}px`);
    };

    const observer = new ResizeObserver(updateClearance);
    observer.observe(element);
    window.addEventListener("resize", updateClearance);
    updateClearance();

    return () => {
      observer.disconnect();
      window.removeEventListener("resize", updateClearance);
      root.style.removeProperty(variable);
    };
  }, [variable]);
}
