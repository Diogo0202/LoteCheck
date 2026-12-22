import { NextRequest, NextResponse } from "next/server";

export function middleware(request: NextRequest) {
  const sessionCookie = process.env.LOTECHECK_SESSION_COOKIE ?? "lotecheck-session";

  if (!request.cookies.has(sessionCookie)) {
    return NextResponse.redirect(new URL("/login", request.url));
  }

  return NextResponse.next();
}

export const config = { matcher: ["/", "/chamados", "/perfil", "/novo-lote", "/auditoria/:path*"] };
