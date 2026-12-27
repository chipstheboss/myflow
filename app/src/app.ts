import Fastify, { type FastifyInstance, type FastifyServerOptions } from 'fastify'
import { collectDefaultMetrics, Histogram, Registry } from 'prom-client'

export function buildApp(options: FastifyServerOptions = {}): FastifyInstance {
  const app = Fastify(options)
  const registry = new Registry()
  collectDefaultMetrics({ register: registry })

  // Its _count series also gives the request total and the error rate.
  const duration = new Histogram({
    name: 'http_request_duration_seconds',
    help: 'HTTP request duration in seconds',
    labelNames: ['method', 'route', 'status'],
    buckets: [0.01, 0.05, 0.1, 0.3, 0.5, 1, 3],
    registers: [registry],
  })

  app.addHook('onResponse', async (request, reply) => {
    // The route pattern, never the raw URL, so visitors cannot create endless series.
    const route = request.routeOptions.url ?? 'unknown'
    duration.observe({ method: request.method, route, status: reply.statusCode }, reply.elapsedTime / 1000)
  })

  app.get('/', async () => ({ name: 'myflow', version: process.env.APP_VERSION ?? 'dev' }))

  // Live: the process answers. Ready: it can receive traffic (dependencies will be checked here).
  app.get('/health/live', async () => ({ status: 'ok' }))
  app.get('/health/ready', async () => ({ status: 'ok' }))

  app.get('/metrics', async (_request, reply) => {
    reply.type(registry.contentType)
    return registry.metrics()
  })

  return app
}
