import type { CapacitorConfig } from '@capacitor/cli';

// Version shown to the server in the WebView User-Agent ("MsgCRMApp/1.0.0+10000"); CI sets both from the git tag.
const versionName = process.env.APP_VERSION_NAME ?? '1.0.0';
const versionCode = process.env.APP_VERSION_CODE ?? '10000';

const config: CapacitorConfig = {
    appId: 'in.msgcrm.app',
    appName: 'MsgCRM',
    webDir: 'www',
    server: {
        url: 'https://login.msgcrm.in',
        // Only our own hosts stay inside the app; every other link (wa.me, browser links) opens outside it.
        allowNavigation: ['login.msgcrm.in', 'loginapi.msgcrm.in'],
        // Shown when the site cannot be loaded (no internet).
        errorPath: 'offline.html',
        cleartext: false,
    },
    android: {
        appendUserAgent: `MsgCRMApp/${versionName}+${versionCode}`,
        allowMixedContent: false,
        captureInput: true,
        webContentsDebuggingEnabled: false,
    },
    plugins: {
        SplashScreen: { launchShowDuration: 1200, launchAutoHide: true, backgroundColor: '#0A1F1A', showSpinner: false, androidScaleType: 'CENTER_CROP' },
        StatusBar: { backgroundColor: '#0A1F1A', style: 'DARK', overlaysWebView: false },
    },
};

export default config;
