# Ukrposhta e-commerce API (eCom, status tracking, address classifier)

Collected 2026-11-01 for the CRM Ukrposhta integration. Sources:
- Developer portal https://dev.ukrposhta.ua/documentation — PDFs: `API_documentation_16102026_ua.pdf` (current, UA), `API_documentation_09032026_eng.pdf`,
  `how-to-use-api-27062024-eng.pdf`, `Status-tracking-API-04032026.pdf`, `address-classifier-v3.22-25092026.pdf`, `International_documentation_19102026.pdf`
- SwaggerHub: https://app.swaggerhub.com/apis-docs/Ukrpost/ukrpost-api/1.0
- Working reference implementation already installed on the store: `maruderm.dev/wp-content/plugins/morkva-ua-shipping/classes/shipping_methods/ukr-poshta/`
- Support: api-support@ukrposhta.ua (send method, URL, body and response)

## Connection
| Purpose | Production | Sandbox |
|---|---|---|
| eCom (addresses, clients, shipments, groups) | `https://www.ukrposhta.ua/ecom/0.0.1/` | `https://dev.ukrposhta.ua/ecom/0.0.1/` |
| Stickers / forms (PDF) | `https://www.ukrposhta.ua/forms/ecom/0.0.1/` | `https://dev.ukrposhta.ua/forms/ecom/0.0.1/` |
| Status tracking | `https://www.ukrposhta.ua/status-tracking/0.0.1/` | not documented |
| Address classifier | `https://www.ukrposhta.ua/address-classifier-ws/` (needs `Accept: application/json`, else XML) | — |

Credentials (issued by the Ukrposhta manager with the contract annex; not self-service; sandbox and production are separate sets):
| Name in the annex | Use |
|---|---|
| PRODUCTION BEARER eCom | `Authorization: Bearer …` on eCom, forms and address classifier |
| PRODUCTION BEARER StatusTracking | `Authorization: Bearer …` on status tracking |
| PROD_COUNTERPARTY TOKEN | `?token=…` query parameter on every eCom call except `/addresses` |
| COUNTERPARTY UUID | the sender counterparty |
| SANDBOX BEARER eCom / StatusTracking, SAND_COUNTERPARTY TOKEN | the same for the sandbox |

Shipments created in the Ukrposhta personal cabinet are not visible through the API and vice versa.

## CRM connection test (read-only)
1. eCom bearer: `GET address-classifier-ws/get_city_by_region_id_and_district_id_and_city_ua?region_id=&district_id=&city_ua=Київ&fuzzy=1`
   (`Accept: application/json`). A body with `fault` (or 401/403) means the bearer is rejected — this is the check the morkva plugin uses.
2. Counterparty token: `GET ecom/0.0.1/clients/phone?token=…&countryISO3166=UA&phoneNumber=…` — read-only lookup; only when a sender phone is set (unverified response for unknown phone).
3. Tracking bearer: `GET status-tracking/0.0.1/statuses/last?barcode=<known barcode>` — read-only; 401/403 means rejected.

## eCom operations (`?token=` where marked)
**Addresses** (bearer only): `POST /addresses` (`postcode` 5 digits **req**, `region`, `district`, `city`, `street`, `houseNumber`, `apartmentNumber`, `country`=UA) → `{id, detailedInfo, …}` ·
`GET /addresses/{id}` · `PUT /addresses/description/{id}` · `GET /addresses/availability-checking/from/{senderPostcode}/to/{recipientPostcode}`

**Clients** (token): `POST /clients` (`type` INDIVIDUAL | COMPANY | PRIVATE_ENTREPRENEUR, `name`, `addressId` **req**, `phoneNumber`, `email`, `bankAccount` IBAN, `edrpou` (COMPANY), `tin` (FOP), `firstName`/`lastName`/`middleName`, `externalId`) → `{uuid, counterpartyUuid, addressId, addresses[], phones[], …}` ·
`GET /clients/{uuid}` · `PUT /clients/{uuid}` · `GET /clients/external-id/{externalId}` · `GET /clients/phone?countryISO3166=UA&phoneNumber=` · `GET /client-addresses|client-emails|client-phones?clientUuid=` · `DELETE /client-phones|client-addresses|client-emails/{uuid}` · post-pay recipients `GET|POST|DELETE /clients/{uuid}/post-pay-recipients[/{id}]`

**Shipments** (token): `POST /shipments` (single or array) — `sender{uuid}` **req**, `recipient{uuid}` **req**, `deliveryType` W2W | W2D | D2W | D2D **req**,
`parcels[]{weight (g), length, width, height (cm), declaredPrice, name, description}` **req**, `type` EXPRESS (default) | STANDARD | DOCUMENT | CARGO, `recipientPhone`, `recipientEmail`,
`postPay` (UAH COD), `postPayRecipientUuid`, `transferPostPayToBankAccount`, `paidByRecipient`, `checkOnDelivery`, `onFailReceiveType` (RETURN | PROCESS_AS_REFUSAL), `sms`, `externalId`, `description` (≤40) →
`{uuid, barcode, deliveryPrice, rawDeliveryPrice, returnDeliveryPrice, lifecycle{status, statusDate}, deliveryDate, …}` ·
`GET /shipments/{uuidOrBarcode}` · `GET /shipments/{barcode}/lifecycle` (used by the plugin) · `PUT /shipments/{uuid}` · `DELETE /shipments/{uuid}` (only before registration at the branch).
Statuses: CREATED, REGISTERED, DELIVERING, IN_DEPARTMENT, DELIVERED, RETURNING, RETURNED, STORAGE, FORWARDING, CANCELED, DELETED.
Limits: 30 kg per one-parcel shipment, longest side 120 cm; COD caps 100 000 (bank) / 50 000 (cash) / 29 999 (card) UAH.

**Price:** `POST /domestic/delivery-price`, `POST /international/delivery-price` (used by the plugin; body = shipment-like `{weight, length, deliveryType, type, senderAddressId|addressFrom.postcode, recipientAddressId|addressTo.postcode, declaredPrice, postPay}` — verify against section 6 of the spec).

**Shipment groups** (token): `POST /shipment-groups` `{name, clientUuid, type}` · `POST /shipment-groups/{groupUuid}/shipments/{shipmentUuid}` · `POST /shipment-groups/{groupUuid}/shipments`

**Forms** (forms host, token): `GET /shipments/{uuid|barcode}/sticker` (PDF, 100×100) · `GET /shipment-groups/{uuid}/sticker` · `GET /shipment-groups/{uuid}/form103a`

## Status tracking (StatusTracking bearer)
`GET /statuses?barcode=&lang=en` · `GET /statuses/last?barcode=` · `POST /statuses` (≤50 barcodes) · `POST /statuses/last` (≤100) · `POST /statuses/with-not-found` · `POST /statuses/last/with-not-found` ·
`POST /extra-statuses/last` `[{barcode, recipientPhoneNumber}]` · `GET /barcodes/{barcode}/route`.
Event: `barcode, step, date, index, name, event, eventName, country, eventReason, eventReason_id, mailType, indexOrder`.
Main event codes: 10100 registered · 20700/20800 delivering · 21700 in department · 41000 delivered · 41010 returned · 31200 returning · 31300/31400 forwarding · 10600/10602 cancelled · 21400 storage.
Error body example: `{"code":"UPE02000","message":"Specified shipment has no tracking service"}`.

## Address classifier (eCom bearer, GET, `{"Entries":{"Entry":[…]}}`)
`get_regions_by_region_ua?region_name=` · `get_districts_by_region_id_and_district_ua?region_id=&district_ua=` · `get_city_by_region_id_and_district_id_and_city_ua?region_id=&district_id=&city_ua=&fuzzy=1` ·
`get_street_by_region_id_and_district_id_and_city_id_and_street_ua?city_id=&street_ua=` · `get_addr_house_by_street_id?street_id=&housenumber=` · `get_postoffices_by_postcode_cityid_cityvpzid?city_id=` ·
`get_postoffices_by_postindex?pi=` · `get_postoffices_by_city_id?city_id=` · `get_postoffices_by_geolocation?lat=&long=&maxdistance=` · `get_postoffices_openhours_by_postindex?pc=` · `get_courierarea_by_postindex?postindex=` · `get_address_by_postcode?postcode=` · `get_city_details_by_postcode?postcode=`

## Not verified
Rate limits, full error-code annex (J), tracking sandbox host, exact delivery-price body.
