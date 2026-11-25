import assert from 'node:assert/strict';
import { test } from 'node:test';
import { landingPageCount, landingPageRows, storefrontLandingUrl } from '../frontend/src/app/features/staff/website-tracking-landing-links.ts';

test('public landing paths stay inside the production retail storefront', () => {
  assert.equal(storefrontLandingUrl('/'), 'https://www.maruderm.com.ua/');
  assert.equal(storefrontLandingUrl('/ru/catalog/face'), 'https://www.maruderm.com.ua/ru/catalog/face');
  assert.equal(storefrontLandingUrl('/catalog/догляд'), 'https://www.maruderm.com.ua/catalog/%D0%B4%D0%BE%D0%B3%D0%BB%D1%8F%D0%B4');
});

test('non-store URLs, ambiguous paths and masked private routes remain plain text', () => {
  for (const path of [
    'https://other.example/', '//other.example/x', '/\\other.example/x', '/%2fother.example/x',
    '/catalog/../account', '/catalog/%2e%2e/account', '/catalog?q=x', '/catalog#fragment',
    '/catalog%00', '/catalog/%', '/account', '/ru/account/orders/123', '/checkout/success',
    '/ru/shop-checkout/order-pay/123', '/%61ccount', '/wholesale/orders',
  ]) assert.equal(storefrontLandingUrl(path), null, path);
});

test('preloaded landing rows paginate in fifteens without losing or duplicating entries', () => {
  const rows = Array.from({ length: 50 }, (_, i) => i + 1);
  const groups = Array.from({ length: landingPageCount(rows.length) }, (_, i) => landingPageRows(rows, i + 1));
  assert.deepEqual(groups.map(group => group.length), [15, 15, 15, 5]);
  assert.deepEqual(groups.flat(), rows);
  assert.deepEqual(landingPageRows(rows, 5), [46, 47, 48, 49, 50]);
  assert.deepEqual(landingPageRows([], 1), []);
});
