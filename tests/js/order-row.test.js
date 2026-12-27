// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest';
import Order from '../../assets/js/orders/order';

const orderData = {
  id: 1,
  url: 'order-slug',
  customer: '<img src=x onerror=alert(1)> Coade',
  amount: '10,00 €',
  total: '10,00 €',
  created: '2026-12-01 10:00:00',
  payment_mode: null,
  payment_date: null,
  shipping_mode: 'normal',
  shipping_date: null,
  shipping_amount: '0,00 €',
  followup_date: null,
  cancel_date: null,
};

describe('order row', () => {
  it('displays the customer name as text', () => {
    // given
    const order = new Order(orderData);
    order.updateStatus();

    // when
    const row = order.getRow();

    // then
    const customerCell = row.querySelector('.customer');
    expect(customerCell.textContent).toBe('<img src=x onerror=alert(1)> Coade');
    expect(customerCell.querySelector('img')).toBeNull();
  });
});
