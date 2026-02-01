import { defineConfig } from 'vite'
import { resolve } from 'path'

export default defineConfig({
  build: {
    // Output to dist directory
    outDir: 'dist',
    // Don't clean dist on build (PHP files might be there)
    emptyOutDir: true,
    rollupOptions: {
      input: {
        // Entry points for the application
        app: resolve(__dirname, 'js/app.js'),
        schedule: resolve(__dirname, 'js/schedule.js'),
        orders: resolve(__dirname, 'js/orders.js'),
        profile: resolve(__dirname, 'js/profile.js'),
        tariffs: resolve(__dirname, 'js/tariffs.js'),
        filterOptions: resolve(__dirname, 'js/filterOptions.js'),
      },
      output: {
        // Organize output files
        entryFileNames: 'js/[name].js',
        chunkFileNames: 'js/[name]-[hash].js',
        assetFileNames: (assetInfo) => {
          if (assetInfo.name.endsWith('.css')) {
            return 'styles/[name][extname]'
          }
          return 'assets/[name]-[hash][extname]'
        }
      }
    }
  },
  // Specify public directory for static assets
  publicDir: false,
})
