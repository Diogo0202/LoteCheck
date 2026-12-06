import type { Metadata } from "next";
import { Geist, Geist_Mono } from "next/font/google";
import { Tema } from "@/components/tema";
import "./globals.css";

const geistSans = Geist({
  variable: "--font-geist-sans",
  subsets: ["latin"],
});

const geistMono = Geist_Mono({
  variable: "--font-geist-mono",
  subsets: ["latin"],
});

export const metadata: Metadata = {
  title: { default: "LoteCheck", template: "%s | LoteCheck" },
  description: "Conferência de lotes de ajustes de ponto e acompanhamento por supervisor.",
  robots: { index: false, follow: false },
};

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html lang="pt-BR" suppressHydrationWarning>
      <body
        className={`${geistSans.variable} ${geistMono.variable} antialiased`}
      >
        <Tema>{children}</Tema>
      </body>
    </html>
  );
}
