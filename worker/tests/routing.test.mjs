import { after, before, describe, test } from 'node:test'
import assert from 'node:assert/strict'
import { mkdirSync, writeFileSync } from 'node:fs'
import { mkdtemp, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { createSite } from './support/site.mjs'

describe('assets and alternative domains', () => {
  let site
  let dir
  before(async () => {
    dir = await mkdtemp(join(tmpdir(), 'fw-assets-'))
    mkdirSync(join(dir, 'about'))
    writeFileSync(join(dir, 'index.html'), 'home')
    writeFileSync(join(dir, '404.html'), 'missing')
    writeFileSync(join(dir, 'about/index.html'), 'about')
    site = await createSite({
      vars: { ALT_DOMAINS: 'www.shop.test, other.test' },
      assets: {
        directory: dir,
        binding: 'ASSETS',
        run_worker_first: true,
        routerConfig: { has_user_worker: true, invoke_user_worker_ahead_of_assets: true },
        assetConfig: {
          html_handling: 'auto-trailing-slash',
          not_found_handling: '404-page',
        },
      },
    })
  })
  after(async () => {
    await site.dispose()
    await rm(dir, { recursive: true })
  })

  test('alternative hosts redirect to the main domain with path and query', async () => {
    const visitor = site.client()
    const response = await visitor.get('https://www.shop.test/about/?a=1&b=%20x')
    assert.equal(response.status, 301)
    assert.equal(response.headers.get('location'), 'https://shop.test/about/?a=1&b=%20x')
    assert.equal((await visitor.get('https://OTHER.test/')).status, 301)
    assert.equal((await visitor.post('https://www.shop.test/api/forms', {})).status, 308)
  })

  test('the main host and workers.dev serve pages, 404 and JSON 404', async () => {
    const visitor = site.client()
    assert.equal((await visitor.get('/')).text, 'home')
    assert.equal((await visitor.get('https://shop.acme.workers.dev/about/')).text, 'about')
    const missing = await visitor.get('/nope/')
    assert.deepEqual([missing.status, missing.text], [404, 'missing'])
    const api = await visitor.get('/api/nope')
    assert.deepEqual([api.status, api.json], [404, { error: 'not_found' }])
  })
})
