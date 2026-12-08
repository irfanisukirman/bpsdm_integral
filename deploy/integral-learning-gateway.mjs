import { createServer, request as upstreamRequest } from 'node:http';

const listenPort = Number(process.env.INTEGRAL_GATEWAY_PORT ?? 8080);
const webPort = Number(process.env.INTEGRAL_WEB_PORT ?? 8000);
const learningPort = Number(process.env.INTEGRAL_LEARNING_PORT ?? 8001);

const learningPath = /^\/participant\/training\/[^/]+\/ruang-belajar(?:\/|$)/;
const publicAssets = /^\/(?:assets|build|storage|vendor)\//;
const certificatePath = /^\/participant\/training\/[^/]+\/ruang-belajar\/aktivitas\/[^/]+\/sertifikat\/?$/;
const hopByHop = ['connection', 'keep-alive', 'proxy-authenticate', 'proxy-authorization',
    'te', 'trailer', 'transfer-encoding', 'upgrade'];

function endToEndHeaders(headers) {
    const result = { ...headers };
    for (const name of [...hopByHop, ...(headers.connection ?? '').toLowerCase().split(',')]) {
        delete result[name.trim()];
    }
    return result;
}

createServer((incoming, outgoing) => {
    if (!incoming.url?.startsWith('/') || incoming.url.startsWith('//')) {
        outgoing.writeHead(400).end('Invalid request target');
        return;
    }

    const pathname = new URL(incoming.url, 'http://127.0.0.1').pathname;
    const asset = publicAssets.test(pathname) && ['GET', 'HEAD'].includes(incoming.method);
    const learning = learningPath.test(pathname) && !certificatePath.test(pathname);
    const port = learning ? learningPort : webPort;
    const host = `127.0.0.1:${listenPort}`;
    const headers = endToEndHeaders(incoming.headers);
    for (const name of Object.keys(headers)) {
        if (name.startsWith('x-forwarded-') || name === 'forwarded') delete headers[name];
    }
    Object.assign(headers, {
        host,
        'x-forwarded-host': host,
        'x-forwarded-port': String(listenPort),
        'x-forwarded-proto': 'http',
        'x-forwarded-for': incoming.socket.remoteAddress,
    });

    function forward(port, canRetryOnLearning) {
        const proxy = upstreamRequest({
            hostname: '127.0.0.1',
            port,
            path: incoming.url,
            method: incoming.method,
            headers,
        }, response => {
            outgoing.writeHead(response.statusCode, endToEndHeaders(response.headers));
            response.on('error', () => outgoing.destroy());
            response.pipe(outgoing);
        });

        proxy.on('error', () => {
            if (outgoing.destroyed) return;
            if (outgoing.headersSent) {
                outgoing.destroy();
                return;
            }
            if (canRetryOnLearning) {
                forward(learningPort, false);
                return;
            }
            outgoing.writeHead(502, { 'content-type': 'text/plain; charset=utf-8' });
            outgoing.end(learning ? 'Proses Ruang Belajar sedang tidak tersedia.' : 'Proses Integral Utama sedang tidak tersedia.');
        });

        outgoing.once('close', () => {
            if (!outgoing.writableEnded) proxy.destroy();
        });
        if (asset) {
            proxy.end();
        } else {
            incoming.pipe(proxy);
        }
    }

    forward(port, asset);
}).listen(listenPort, '127.0.0.1', () => {
    console.log(`Gateway lokal http://127.0.0.1:${listenPort} | Integral :${webPort} | Ruang Belajar :${learningPort}`);
});
