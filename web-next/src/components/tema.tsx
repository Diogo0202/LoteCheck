"use client";

import { ThemeProvider } from "next-themes";

export function Tema({ children }: { children: React.ReactNode }) {
  return <ThemeProvider attribute="class" defaultTheme="system" disableTransitionOnChange>
    {children}
  </ThemeProvider>;
}
