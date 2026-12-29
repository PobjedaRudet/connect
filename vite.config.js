import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');

    const devServerUrl = env.VITE_DEV_SERVER_URL || undefined; // e.g. http://192.168.1.10:5173
    const hmrHost = env.VITE_HMR_HOST || undefined; // e.g. 192.168.1.10
    const devServerPort = devServerUrl ? Number(new URL(devServerUrl).port) || undefined : undefined;

    return {
        server: {
            host: true,
            port: 5273,
            strictPort: true,
            cors: true,
            port: devServerPort,
            strictPort: Boolean(devServerPort),
            origin: devServerUrl,
            hmr: hmrHost ? { host: hmrHost, clientPort: devServerPort } : undefined,
        },
        plugins: [
            laravel({
                input: ['resources/js/app.js', 'resources/css/app.css'],
                refresh: true,
            }),
            vue({
                template: {
                    transformAssetUrls: {
                        base: null,
                        includeAbsolute: false,
                    },
                },
            }),
        ],
    };
});
