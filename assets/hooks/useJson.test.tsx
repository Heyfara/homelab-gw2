import { act, renderHook, waitFor } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { REFRESH_RETRIES, REFRESH_RETRY_MS, REFRESHING_HEADER } from '../http/refreshing'
import { useJson } from './useJson'

let responses: { value: number; refreshing: boolean }[]

beforeEach(() => {
  vi.useFakeTimers({ shouldAdvanceTime: true })
  vi.spyOn(globalThis, 'fetch').mockImplementation(async () => {
    const next = responses.length > 1 ? responses.shift()! : responses[0]!
    return Response.json({ value: next.value }, { headers: next.refreshing ? { [REFRESHING_HEADER]: '1' } : {} })
  })
})

afterEach(() => {
  vi.useRealTimers()
})

describe('useJson', () => {
  it('redemande en silence les données en cours de relecture côté serveur', async () => {
    responses = [
      { value: 1, refreshing: true },
      { value: 2, refreshing: false },
    ]
    const { result } = renderHook(() => useJson<{ value: number }>('/api/x'))

    await waitFor(() => expect(result.current.data?.value).toBe(1))
    expect(result.current.refreshing).toBe(true)

    await act(() => vi.advanceTimersByTimeAsync(REFRESH_RETRY_MS))
    await waitFor(() => expect(result.current.data?.value).toBe(2))
    expect(result.current.refreshing).toBe(false)
    expect(result.current.loading).toBe(false)
    expect(fetch).toHaveBeenCalledTimes(2)
  })

  it('abandonne après quelques essais', async () => {
    responses = [{ value: 1, refreshing: true }]
    const { result } = renderHook(() => useJson<{ value: number }>('/api/x'))

    for (let i = 0; i < REFRESH_RETRIES + 2; i++) {
      await act(() => vi.advanceTimersByTimeAsync(REFRESH_RETRY_MS))
    }
    expect(fetch).toHaveBeenCalledTimes(REFRESH_RETRIES + 1)
    expect(result.current.refreshing).toBe(false)
    expect(result.current.data?.value).toBe(1)
  })
})
