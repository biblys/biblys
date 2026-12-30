// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import Shipping from '../../assets/js/shipping';

const option = {
  id: 1,
  mode: 'Colissimo',
  type: 'colissimo',
  zone_id: 1,
  zone_name: 'France',
  max_weight: 1000,
  min_amount: null,
  max_amount: null,
  max_articles: null,
  fee: 100,
  info: null,
  is_compliant_with_french_law: true,
};

function respondWith(data) {
  return Promise.resolve({ status: 200, json: () => Promise.resolve(data) });
}

async function renderShippingTable(updatedOption) {
  document.body.innerHTML = `
    <table id="shipping-table"><tbody></tbody></table>
    <button id="add-range"></button>
    <div id="new-range-form"></div>
  `;
  window.fetch = vi.fn((url, { method } = {}) => {
    if (url === '/api/admin/shipping/zones') return respondWith([{ id: 1, name: 'France' }]);
    if (method === 'PUT') return respondWith(updatedOption);
    return respondWith([option]);
  });
  const shipping = new Shipping();
  await vi.waitFor(() => expect(shipping.fees).toHaveLength(1));
  return shipping;
}

describe('shipping options table', () => {
  beforeEach(() => {
    window.currency = amount => `${amount.toFixed(2)} €`;
    window.confirm = vi.fn(() => true);
    window._alert = vi.fn();
    window.Biblys = { Notification: class { remove() {} } };
    globalThis.Biblys = window.Biblys;
  });

  it('replaces the edited row when the updated option has a new id', async () => {
    // given
    const shipping = await renderShippingTable({ ...option, id: 2, fee: 200 });
    document.querySelector('[aria-label^="modifier"]').parentElement.click();
    const form = await vi.waitFor(() => {
      const editForm = document.querySelector('#shipping-table form');
      expect(editForm).not.toBeNull();
      return editForm;
    });

    // when
    form.dispatchEvent(new Event('submit', { cancelable: true }));

    // then
    await vi.waitFor(() => expect(document.querySelector('#shipping-table form')).toBeNull());
    const rows = document.querySelectorAll('#shipping-table tbody tr');
    expect(shipping.fees.map(fee => fee.id)).toEqual([2]);
    expect(rows).toHaveLength(1);
    expect(rows[0].textContent).toContain('2.00 €');
  });

  it('keeps the table and the form when the update is refused', async () => {
    // given
    const message = 'Veuillez recharger la page.';
    const removeLoader = vi.fn();
    window.Biblys.Notification = class { remove = removeLoader; };
    await renderShippingTable({ error: { message } });
    document.querySelector('[aria-label^="modifier"]').parentElement.click();
    const form = await vi.waitFor(() => {
      const editForm = document.querySelector('#shipping-table form');
      expect(editForm).not.toBeNull();
      return editForm;
    });

    // when
    form.dispatchEvent(new Event('submit', { cancelable: true }));

    // then
    await vi.waitFor(() => expect(removeLoader).toHaveBeenCalled());
    expect(window._alert).toHaveBeenCalledWith(new Error(message));
    expect(document.querySelector('#shipping-table tbody').textContent).toContain('1.00 €');
    expect(document.querySelector('#shipping-table form')).not.toBeNull();
  });

  it('keeps the table and the form when the creation is refused', async () => {
    // given
    const message = 'Une erreur est survenue.';
    const removeLoader = vi.fn();
    window.Biblys.Notification = class { remove = removeLoader; };
    const shipping = await renderShippingTable(option);
    window.fetch = vi.fn((url) => {
      if (url === '/api/admin/shipping/zones') return respondWith([{ id: 1, name: 'France' }]);
      return respondWith({ error: { message } });
    });
    document.querySelector('#add-range').click();
    const form = await vi.waitFor(() => {
      const addForm = document.querySelector('#new-range-form form');
      expect(addForm).not.toBeNull();
      return addForm;
    });

    // when
    form.dispatchEvent(new Event('submit', { cancelable: true }));

    // then
    await vi.waitFor(() => expect(removeLoader).toHaveBeenCalled());
    expect(window._alert).toHaveBeenCalledWith(new Error(message));
    expect(shipping.fees).toHaveLength(1);
    expect(document.querySelector('#new-range-form form')).not.toBeNull();
  });
});
