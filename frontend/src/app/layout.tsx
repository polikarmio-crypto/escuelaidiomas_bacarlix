import './globals.css';
import type { Metadata } from 'next';
import AppShell from '../components/ContenedorPrincipal';
import Providers from '../components/Proveedores';

export const metadata: Metadata = {
  title: 'Escuela de Idiomas del Ejército | SACA',
  description: 'Sistema de Gestión Académica - Escuela de Idiomas del Ejército de Bolivia',
  icons: {
    icon: '/images/logos/logo-eie.png',
    apple: '/images/logos/logo-eie.png',
  },
};

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="es" suppressHydrationWarning>
      <head>
        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossOrigin="anonymous" />
        <link
          href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700;800&display=swap"
          rel="stylesheet"
        />
        <script
          dangerouslySetInnerHTML={{
            __html: `
              try {
                var t = localStorage.getItem('eie_theme');
                if (!t) {
                  t = 'dark';
                }
                if (t === 'dark' || t === 'high-contrast') {
                  document.documentElement.setAttribute('data-theme', t);
                  document.documentElement.classList.add('dark');
                } else {
                  document.documentElement.setAttribute('data-theme', 'light');
                  document.documentElement.classList.remove('dark');
                }
              } catch (e) {}
            `,
          }}
        />
      </head>
      <body className="text-base antialiased">
        <Providers>
          <AppShell>{children}</AppShell>
        </Providers>
      </body>
    </html>
  );
}
