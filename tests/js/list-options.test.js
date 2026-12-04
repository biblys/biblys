/**
 * Copyright (C) 2026 Clément Latzarus
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, version 3.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

const script = readFileSync(
  new URL('../../public/common/js/_list.js', import.meta.url),
  'utf8',
);

function createElement(dataset = {}) {
  const listeners = {};
  return {
    dataset,
    textContent: 'choix',
    innerHTML: '',
    addEventListener: (type, listener) => { listeners[type] = listener; },
    setAttribute: () => {},
    removeAttribute: () => {},
    toggleAttribute: () => {},
    click: () => listeners.click({ preventDefault: () => {} }),
  };
}

// _list.js is a global script: it can only be run, not imported
function loadList({ search, filters = [], sorts = [] }) {
  const applyButton = createElement();
  const location = { search, pathname: '/o/auteur/', href: `https://example.org/o/auteur/${search}` };
  let start;
  const document = {
    addEventListener: (type, listener) => { start = listener; },
    getElementById: () => applyButton,
    querySelectorAll: (selector) => (selector.startsWith('#listFilter') ? filters : sorts),
    querySelector: () => createElement(),
  };
  new Function('document', 'window', script)(document, { location });
  start();
  return { applyButton, location };
}

describe('list options', () => {
  it('applies the chosen filter and sort order and goes back to the first page', () => {
    const filter = createElement({ q: 'Fleuve etat:neuf', color: 'green' });
    const sort = createElement({ o: 'best_price', d: '0' });
    const { applyButton, location } = loadList({ search: '?q=Fleuve&p=3', filters: [filter], sorts: [sort] });

    filter.click();
    sort.click();
    applyButton.click();

    expect(location.href).toBe('/o/auteur/?q=Fleuve+etat%3Aneuf&o=best_price&d=0');
  });

  it('removes the search query when the chosen filter has none', () => {
    const allBooks = createElement({ color: 'black' });
    const { applyButton, location } = loadList({ search: '?q=etat%3Aneuf', filters: [allBooks] });

    allBooks.click();
    applyButton.click();

    expect(location.href).toBe('/o/auteur/');
  });
});
