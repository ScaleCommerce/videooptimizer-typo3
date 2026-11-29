// Control of the fake API from the specs.
export const FAKE = process.env.E2E_FAKE_API || 'http://localhost:9411';
export const IDS = {
  library: '11111111-1111-4111-8111-111111111111',
  deliveryLibrary: '22222222-2222-4222-8222-222222222222',
  video: 'aaaaaaaa-0001-4000-8000-000000000001',
  video2: 'aaaaaaaa-0002-4000-8000-000000000002',
  video3: 'aaaaaaaa-0003-4000-8000-000000000003',
  processing: 'aaaaaaaa-0004-4000-8000-000000000004',
  delivery: 'aaaaaaaa-0005-4000-8000-000000000005',
  unknown: 'ffffffff-ffff-4fff-8fff-ffffffffffff',
};

export const fake = {
  async reset() {
    await fetch(`${FAKE}/__fake/reset`, { method: 'POST' });
  },
  async mode(values) {
    await fetch(`${FAKE}/__fake/mode`, { method: 'POST', body: JSON.stringify(values) });
  },
  async remove(uuid) {
    await fetch(`${FAKE}/__fake/remove`, { method: 'POST', body: JSON.stringify({ uuid }) });
  },
  async calls() {
    return (await fetch(`${FAKE}/__fake/calls`)).json();
  },
};
