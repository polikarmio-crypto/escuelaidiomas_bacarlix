import NextAuth from 'next-auth';
import GoogleProvider from 'next-auth/providers/google';

const DOMINIO_INSTITUCIONAL = '@idiomas.ejercito.mil.bo';
const backendUrl = process.env.BACKEND_INTERNAL_URL || 'http://localhost:8000';

const handler = NextAuth({
  providers: [
    GoogleProvider({
      clientId: process.env.GOOGLE_CLIENT_ID || '',
      clientSecret: process.env.GOOGLE_CLIENT_SECRET || '',
      authorization: {
        params: {
          prompt: 'select_account',
          access_type: 'offline',
          response_type: 'code',
          hd: 'idiomas.ejercito.mil.bo',
        },
      },
    }),
  ],
  secret: process.env.NEXTAUTH_SECRET || 'saca_super_secret_key_2026',
  pages: {
    signIn: '/login',
    error: '/login',
  },
  callbacks: {
    async signIn({ user, profile }) {
      const email = (user?.email || profile?.email || '').toLowerCase().trim();
      if (!email || !email.endsWith(DOMINIO_INSTITUCIONAL)) {
        return '/login?error=AccesoRestringido';
      }

      try {
        const res = await fetch(`${backendUrl}/api/v1/auth/google`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ email }),
        });

        if (!res.ok) {
          return '/login?error=AccesoRestringido';
        }

        const data = await res.json();
        if (!data?.usuario) {
          return '/login?error=AccesoRestringido';
        }

        (user as unknown as Record<string, unknown>).backendUser = data.usuario;
        (user as unknown as Record<string, unknown>).backendToken = data.token;
        return true;
      } catch {
        return '/login?error=AccesoRestringido';
      }
    },
    async jwt({ token, user }) {
      if (user) {
        const u = user as unknown as Record<string, unknown>;
        if (u.backendUser) {
          token.backendUser = u.backendUser;
        }
        if (u.backendToken) {
          token.backendToken = u.backendToken;
        }
      }
      return token;
    },
    async session({ session, token }) {
      if (session.user) {
        const sUser = session.user as Record<string, unknown>;
        if (token.backendUser) {
          sUser.backendUser = token.backendUser;
        }
        if (token.backendToken) {
          sUser.backendToken = token.backendToken;
        }
      }
      return session;
    },
  },
});

export { handler as GET, handler as POST };
