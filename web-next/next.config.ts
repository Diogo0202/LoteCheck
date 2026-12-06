import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  async rewrites() {
    const api = (process.env.LOTECHECK_API_URL ?? "http://127.0.0.1:8000").replace(/\/$/, "");

    return [
      { source: "/api/:path*", destination: `${api}/api/:path*` },
      { source: "/sanctum/csrf-cookie", destination: `${api}/sanctum/csrf-cookie` },
    ];
  },
};

export default nextConfig;
