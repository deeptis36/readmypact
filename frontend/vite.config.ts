import { rmSync, writeFileSync } from 'node:fs'
import { resolve } from 'node:path'
import vue from '@vitejs/plugin-vue'
import { defineConfig, type Plugin } from 'vite'

function apacheDevServer(): Plugin {
  return {
    name: 'readmypact-apache-dev',
    configureServer(server) {
      const marker = resolve(server.config.root, '.vite-active')
      server.httpServer?.once('listening', () => {
        writeFileSync(marker, String(process.pid))
        const cleanup = () => rmSync(marker, { force: true })
        process.once('exit', cleanup)
        server.httpServer?.once('close', () => {
          process.off('exit', cleanup)
          cleanup()
        })
        server.config.logger.info('  ReadMyPact: http://readmypact.local/')
      })
    },
  }
}

export default defineConfig({
  plugins: [vue(), apacheDevServer()],
  server: {
    host: '127.0.0.1',
    // Extend Vite's file restrictions for local setup notes and Apache files.
    fs: {
      deny: [
        '.env', '.env.*', '*.{crt,pem,key,p12,pfx,cer,der}', '.npmrc', '.yarnrc.yml', '**/.git/**',
        'SETUP-LOG.md', '.htaccess', '*.php', '.vite-active',
      ],
    },
    port: 5173,
    strictPort: true,
    allowedHosts: ['readmypact.local'],
    ws: { path: '/__vite_hmr' },
    watch: { ignored: ['**/.vite-active'] },
  },
})
