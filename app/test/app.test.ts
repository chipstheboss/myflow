import type { FastifyInstance } from 'fastify'
import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import { buildApp } from '../src/app.ts'

let app: FastifyInstance

beforeEach(() => {
  app = buildApp()
})

afterEach(async () => {
  vi.unstubAllEnvs()
  await app.close()
})

test.each(['/health/live', '/health/ready'])('%s answers ok', async (url) => {
  const response = await app.inject(url)
  expect(response.statusCode).toBe(200)
  expect(response.json()).toEqual({ status: 'ok' })
})

test('the home route gives the deployed version', async () => {
  expect((await app.inject('/')).json()).toEqual({ name: 'myflow', version: 'dev' })
  vi.stubEnv('APP_VERSION', 'abc123')
  expect((await app.inject('/')).json()).toEqual({ name: 'myflow', version: 'abc123' })
})

test('metrics count requests by route and status', async () => {
  await app.inject('/health/live')
  const response = await app.inject('/metrics')
  expect(response.headers['content-type']).toContain('text/plain')
  expect(response.body).toContain(
    'http_request_duration_seconds_count{method="GET",route="/health/live",status="200"} 1',
  )
})

test('unknown URLs share one metrics series', async () => {
  expect((await app.inject('/random-1')).statusCode).toBe(404)
  await app.inject('/random-2')
  const { body } = await app.inject('/metrics')
  expect(body).toContain('route="unknown",status="404"} 2')
  expect(body).not.toContain('random-1')
})
