import { buildApp } from './app.ts'

const app = buildApp({ logger: true })

// Kubernetes sends SIGTERM before stopping a pod: finish current requests first.
for (const signal of ['SIGTERM', 'SIGINT'] as const) {
  process.once(signal, async () => {
    await app.close()
    process.exit(0)
  })
}

await app.listen({ host: '0.0.0.0', port: Number(process.env.PORT ?? 3000) })
