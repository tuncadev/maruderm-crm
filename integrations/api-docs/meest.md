# Meest Express API v3.0 (contract "openAPI")

Collected 2026-11-01 for the CRM Meest integration. Read-only use from the CRM until the owner approves writes.

## Sources
- Contract Swagger snapshot (authoritative, 52 operations): `meest-contract.swagger.json` in this folder, copied from
  [shopanaio/carrier-api `release/2.0`](https://github.com/shopanaio/carrier-api/tree/release/2.0/packages/meest-api-client/contracts).
- Official Postman collection: https://documenter.getpostman.com/view/12823986/TVRq1QqQ (not reachable from the build machine).
- PHP client used as a cross-check: https://github.com/yr4ik/meest-express-api-v3

## Connection
| | |
|---|---|
| Base URL | `https://api.meest.com/v3.0/openAPI` (env `MEEST_API_BASE_URL`) |
| Public (no auth) API | `https://publicapi.meest.com` — geo registers and branches, envelope `{status, msg, result}` |
| Credentials | Contract **login** and **password** issued by Meest (business contract). Contract ID (`contractID`, UUID) is needed for some operations; read it with `GET /contractClientInfo/{contractID}` or from the manager. |
| Sign-in | `POST /auth` `{"username","password"}` → `result.token`, `result.refresh_token`, `result.expiresIn` (seconds) |
| Refresh | `POST /refreshToken` `{"refreshToken"}` → same shape |
| Auth header | `token: <token>` on every other call (Swagger `securityDefinitions.token`, apiKey in header) |
| Envelope | `{ "status": "OK" \| "Error", "info": {fieldName, message, messageDetails}, "result": ... }`. An `Error` status can arrive with HTTP 200 — always check `status`. |
| Rate limit | 100 requests/minute (from the shopana client limiter; not in the Swagger) |
| Content type | JSON (`application/json`); XML is also accepted with `text/xml` |

## CRM connection test (read-only)
1. `POST /auth` with the saved login/password → check `status == "OK"` and a token.
2. `GET /branchTypes` with the token → check `status == "OK"` (directory read, no side effects).

## Operation groups
- **Search / directories:** countrySearch, regionSearch, districtSearch, citySearch, zipCodeSearch, addressSearch, addressSearchByCoord, branchTypes, branchSearch, branchSearchGeo, payTerminalSearch. Body for POST searches: `{"filters": {...}}`; `%` works as a wildcard in names.
- **Parcels (writes):** `POST /parcel` create, `PUT /parcel/{parcelID}` update, `DELETE /parcel/{parcelID}/{contractID}`, `PUT /parcelChangeContractID`, `POST /LockParcel` / `UnlockParcel`, `POST /changingParcelBySender`.
- **Parcel reads:** getParcel, parcelStatus, parcelStatusDetails, parcelsList/{dateFrom}, parcelInfoTracking.
- **Pricing:** `POST /calculate`, `POST /calculateExportB2C`, `GET /orderDateInfo/{streetID}`, `GET /specConditions`.
- **Tracking:** tracking/{trackNumber}, trackingDelivered/{dateFrom}/{dateTo}/{page}, trackingByDate/{date}, trackingByPeriod/{from}/{to}.
- **Registers / pickups (writes):** registerBranch, registerPickup (+PUT/DELETE), registersList/{dateFrom}, availableTimeSlots.
- **Print:** print/sticker100/{printValue}, print/sticker100A4, print/register/{printValue}/{contentType}, print/declarationForm/..., print/cn23Form/...
- **Returns:** POST parcelReturn_new, GET parcelReturnReasons.
- **Misc:** contractClientInfo/{contractID}, CheckPhoneOnParcel, contract_validation_check, banners.

Notes from the client author: `placesItems` require `quantity`, `placeWeight`, `placeVolume`; `cardForCOD.ownermobile` is required for COD to card; never auto-retry `POST /parcel`.

## Endpoints (generated from the contract Swagger, info.version 3.0)

### `POST /auth`

Body:
- `username` (string) **required**
- `password` (string) **required**


Response 200:
- `status` (string)
- `fieldName` (string)
- `message` (string)
- `messageDetails` (string)
- `result` (object)
  - `token` (string)
  - `refresh_token` (string)
  - `expiresIn` (integer)

### `POST /refreshToken`

Body:
- `refreshToken` (string) **required**


Response 200:
- `status` (string)
- `fieldName` (string)
- `message` (string)
- `messageDetails` (string)
- `result` (object)
  - `token` (string)
  - `refresh_token` (string)
  - `expiresIn` (integer)

### `POST /addressSearchByCoord`

Body:
- `lat` (number) **required**
- `lon` (number) **required**


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `geoPoint` (object)
    - `lat` (string)
    - `lon` (string)
    - `display_name` (string)
  - `address` (object)
    - `country` (string)
    - `postcode` (string)
    - `region` (string)
    - `city` (string)
    - `county` (string) — county
  - `addressUID` (object)
    - `UIDcity` (string)
    - `UIDstreet` (string)

### `POST /countrySearch`

Body:
- `filters` (object)
  - `countryID` (string)
  - `countryDescr` (string)


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `countryID` (string)
  - `countryDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `alfaCode2` (string)

### `POST /regionSearch`

Body:
- `filters` (object)
  - `regionID` (string)
  - `regionKATUU` (string)
  - `regionDescr` (string)
  - `countryID` (string)
  - `countryDescr` (string)


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `regionID` (string)
  - `regionKATUU` (string)
  - `displayExport` (boolean)
  - `regionDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `countryID` (string)
  - `countryDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)

### `POST /districtSearch`

Body:
- `filters` (object)
  - `districtID` (string)
  - `districtDescr` (string)
  - `regionID` (string)
  - `regionDescr` (string)
  - `districtKATUU` (string)


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string) —  
  - `message` (string) —  
  - `messageDetails` (string) —  
- `result` (array<object>)
  - `districtID` (string)
  - `districtKATUU` (string)
  - `districtDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `regionID` (string)
  - `regionDescr` (object)
    - `descrUA` (string) —  
    - `descrRU` (string) —  
    - `descrEN` (string) —  

### `POST /citySearch`

Body:
- `filters` (object)
  - `cityID` (string)
  - `cityKATUU` (string)
  - `cityDescr` (string)
  - `districtID` (string)
  - `districtDescr` (string)
  - `countryID` (string)
  - `regionID` (string)
  - `regionDescr` (string)
  - `isDeliveryInCity` (boolean)
  - `IsBranchInCity` (boolean)
- `isDirectory` (boolean)


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `cityID` (string)
  - `viewCity` (string)
  - `cityKATUU` (string) —  
  - `cityDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `districtID` (string)
  - `districtDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `regionID` (string)
  - `regionDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `countryID` (string)
  - `isBranchInCity` (boolean)
  - `isDeliveryInCity` (boolean)
  - `deliveryZone` (integer)
  - `deliveryDays` (object)
    - `Mon` (boolean)
    - `Tue` (boolean)
    - `Wed` (boolean)
    - `Thu` (boolean)
    - `Fri` (boolean)
    - `Sat` (boolean)
    - `Sun` (boolean)
  - `latitude` (string)
  - `longitude` (string)
  - `Localization` (string)
  - `isAvailableDoorService` (boolean)
  - `cityLimitsDoorService` (object)
    - `disabledDoorService` (boolean)
    - `weightPlaceMax` (integer)
    - `weightTotalMax` (integer)
    - `volumeTotalMax` (integer)
    - `insuranceTotalMax` (integer)
    - `quantityPlacesMax` (integer)
    - `gabaritesMaxlength` (integer)
    - `gabaritesMaxwidth` (integer)
    - `gabaritesMaxheight` (integer)

### `GET /zipCodeSearch/{zipCode}`

- path `zipCode` (string) required

Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `zipCode` (string)
  - `cityID` (string)
  - `cityDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `districtID` (string)
  - `districtDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `regionID` (string)
  - `regionDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `countryID` (string)
  - `isBranchInCity` (boolean)
  - `deliveryZone` (integer)
  - `deliveryDays` (object)
    - `Mon` (boolean)
    - `Tue` (boolean)
    - `Wed` (boolean)
    - `Thu` (boolean)
    - `Fri` (boolean)
    - `Sat` (boolean)
    - `Sun` (boolean)

### `POST /addressSearch`

Body:
- `filters` (object)
  - `cityID` (string)
  - `addressDescr` (string)
  - `addressID` (string)


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `addressID` (string)
  - `addressDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
    - `descrLoc` (string)
  - `latitude` (number)
  - `longitude` (number)
  - `cityID` (string)
  - `viewCity` (string)
  - `cityDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
    - `descrLoc` (string) —  
  - `Localization` (string)

### `GET /branchTypes`


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
  - `errorCode` (string)
- `result` (array<object>)
  - `branchTypeID` (string)
  - `branchTypeDescr` (object)
    - `descrUA` (string)
    - `type` (string)
    - `typeAPP` (string)
  - `branchLimits` (object)
    - `weightTotalMax` (number)
    - `weightPlaceMax` (number)
    - `volumeTotalMax` (number)
    - `quantityPlacesMax` (number)
    - `insuranceTotalMax` (number)
    - `storageDays` (number)
    - `gabaritesMax` (object)
      - `length` (number)
      - `width` (number)
      - `height` (number)
  - `ClientTypeSubdivisionID` (string)
  - `ClientTypeSubdivision` (string)
  - `ClientTypeDepartmentNameMini` (string)
  - `ClientTypeDepartmentDescription` (string)

### `POST /branchSearch`

Body:
- `filters` (object)
  - `branchID` (string)
  - `branchNumber` (string)
  - `branchNo` (integer)
  - `branchTypeID` (string)
  - `branchDescr` (string)
  - `cityID` (string)
  - `cityDescr` (string)
  - `districtID` (string)
  - `districtDescr` (string)
  - `regionID` (string)
  - `regionDescr` (string)
  - `networkDepartment` (boolean)
  - `networkPartner` (string)
  - `networkPartnerCode` (string)
  - `addressMoreInformation` (string)
- `getCobranding` (boolean)
- `сobrandingCode` (string)


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `branchID` (string)
  - `branchIDref` (string)
  - `branchNo` (integer)
  - `branchCode` (string)
  - `branchNumber` (string)
  - `branchType` (string)
  - `isBranchOpen` (boolean)
  - `isBranchClosed` (boolean)
  - `branchTypeID` (string)
  - `branchTypeDescr` (string)
  - `branchTypeAPP` (string)
  - `branchTypeIDClient` (string)
  - `ClientTypeSubdivision` (string)
  - `ClientTypeSubdivisionID` (string)
  - `ShortName` (string)
  - `FullName` (string)
  - `cash` (boolean)
  - `networkDepartment` (boolean)
  - `networkPartner` (string)
  - `networkPartnerCode` (string)
  - `branchDescr` (object)
    - `descrUA` (string)
    - `descrLoc` (string)
    - `descrSearchUA` (string)
    - `descrSearchLoc` (string)
  - `ManagerReg` (string)
  - `PhoneManagerReg` (string)
  - `EMailManagerReg` (string)
  - `ManagerTer` (string)
  - `PhoneManagerTer` (string)
  - `EMailManagerTer` (string)
  - `ManagerRegDetail` (string)
  - `ManagerTerDetail` (string)
  - `addressID` (string)
  - `addressDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
    - `descrLoc` (string)
  - `addressMoreInformation` (string)
  - `cityID` (string)
  - `viewCity` (string)
  - `cityDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
    - `descrLoc` (string)
  - `districtID` (string)
  - `districtDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
    - `descrLoc` (string)
  - `regionID` (string)

### `GET /branchSearchGeo/{latitude}/{longitude}/{radius}`

- path `latitude` (number) required
- path `longitude` (number) required
- path `radius` (number) required

Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `branchID` (string)
  - `branchNo` (integer)
  - `branchType` (string)
  - `branchTypeID` (string)
  - `branchTypeDesсr` (string)
  - `branchTypeAPP` (string)
  - `isAvailable` (boolean)
  - `isClosed` (boolean)
  - `isDeleted` (boolean)
  - `branchDescr` (object)
    - `descrUA` (string)
    - `descrSearchUA` (string)
  - `addressID` (string)
  - `addressDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `addressMoreInformation` (string)
  - `cityID` (string)
  - `cityDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `regionID` (string)
  - `regionDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `districtID` (string)
  - `districtDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `workingHours` (string)
  - `building` (string)
  - `zipCode` (string)
  - `latitude` (number)
  - `longitude` (number)
  - `favourite` (boolean)
  - `reserve` (boolean)
  - `mylatitude` (number)
  - `mylongitude` (number)
  - `distance` (integer)
  - `radius` (integer)
  - `branchLimits` (object)
    - `weightTotalMax` (number)
    - `volumeTotalMax` (number)
    - `insuranceTotalMax` (number)
    - `weightPlaceMax` (number)
    - `quantityPlacesMax` (integer)
    - `storageDays` (integer)
    - `gabaritesMax` (object)
      - `length` (integer)
      - `width` (integer)

### `GET /payTerminalSearch/{latitude}/{longitude}/{radius}`

- path `latitude` (number) required
- path `longitude` (number) required
- path `radius` (number) required

Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `type` (string)
  - `longitude` (string)
  - `latitude` (string)
  - `payTerminalDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
  - `workingHours` (object)
    - `descrUA` (string)
    - `descrRU` (string)
  - `cityDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
  - `addressDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
  - `addressMoreInformationDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)

### `GET /print/register/{printValue}/{contentType}`

- path `printValue` (string) required
- path `contentType` (string) required

### `GET /print/sticker100/{printValue}`

- path `printValue` (string) required
- query `agent` (string)
- query `page` (integer)

### `GET /print/sticker100A4/{printValue}`

- path `printValue` (string) required
- query `position` (string)

### `GET /parcelStatus/{parcelID}`

- path `parcelID` (string) required

Response 200:
- `status` (string)
- `statusCode` (string)
- `date` (string)

### `GET /parcelStatusDetails/{parcelID}`

- path `parcelID` (string) required

Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
  - `errorCode` (string)
- `result` (object)
  - `parcelNumber` (string)
  - `parcelCode` (string)
  - `senderBranch` (string)
  - `senderBranchNumber` (string)
  - `receiverBranch` (string)
  - `receiverBranchNumber` (string)
  - `senderBranchTMO` (string)
  - `senderBranchTMONumber` (string)
  - `receiverBranchTMO` (string)
  - `receiverBranchTMONumber` (string)
  - `senderService` (string)
  - `receiverService` (string)
  - `statuses` (array<string>)

### `PUT /parcelChangeContractID`

- query `barCode` (string) required
Body:
- `contractID` (string) **required**
- `payType` (string)
- `receiverPay` (string)


Response 200:
- `status` (string) —  
- `info` (object)
  - `fieldName` (string) —  
  - `message` (string) —  
  - `messageDetails` (string) —  
- `result` (object)

### `GET /getParcel/{parcelID}/{searchMode}/{returnMode}`

- path `parcelID` (string) required
- path `searchMode` (string) required
- path `returnMode` (string) required — objectData printCN23 printCP71

Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (object)
  - `parcelNumber` (string)
  - `subAgent` (string)
  - `agent` (string)
  - `notation` (string)
  - `payType` (string)
  - `receiverPay` (string)
  - `COD` (string)
  - `weight` (string)
  - `pudoID` (string)
  - `pudoPointType` (string)
  - `expectedDeliveryDate` (string)
  - `sender` (object)
    - `name` (string)
    - `phone` (string)
    - `zipCode` (string)
    - `branchID` (string)
    - `addressID` (string)
    - `building` (string)
    - `flat` (string)
    - `floor` (string)
    - `service` (string)
  - `receiver` (object)
    - `name` (string)
    - `phone` (string)
    - `zipCode` (string)
    - `branchID` (string)
    - `addressID` (string)
    - `building` (string)
    - `flat` (string)
    - `floor` (string)
    - `service` (string)
  - `placesItems` (array<object>)
    - `quantity` (string)
    - `weight` (string)
    - `volume` (string)
    - `insurance` (string)
    - `packID` (string)
    - `length` (string)
    - `width` (string)
    - `height` (string)
    - `wheels` (string)
    - `size` (string)
  - `specConditionsItems` (array<object>)
    - `conditionID` (string)
  - `contentsItems` (array<object>)
    - `contentName` (string)
    - `quantity` (string)
    - `weight` (string)
    - `value` (string)
    - `customsCode` (string)
    - `country` (string)
  - `codPaymentItems` (array<object>)
    - `agentId` (string)
    - `cod` (string)

### `POST /parcel`

Body:
- `parcelNumber` (string)
- `subAgent` (string)
- `notation` (string)
- `contractID` (string)
- `payType` (string) **required**
- `receiverPay` (boolean) **required**
- `COD` (number)
- `weight` (number)
- `sendingDate` (string)
- `info4Sticker` (boolean)
- `AgentID` (string)
- `orderNumber` (string)
- `barcode` (string)
- `promocode` (string)
- `expectedPickUpDate` (object)
  - `date` (string)
  - `timeFrom` (string)
  - `timeTo` (string)
- `expectedDeliveryDate` (object)
  - `date` (string)
  - `timeFrom` (string)
  - `timeTo` (string)
- `sender` (object)
  - `name` (string) **required**
  - `phone` (string) **required**
  - `zipCode` (string)
  - `branchID` (string) **required**
  - `addressID` (string) **required**
  - `building` (string) **required**
  - `flat` (string)
  - `floor` (integer)
  - `corps` (string)
  - `service` (string) **required**
  - `notation` (string)
  - `countryId` (string)
  - `cityDescr` (string)
- `receiver` (object)
  - `name` (string) **required**
  - `phone` (string) **required**
  - `zipCode` (string)
  - `branchID` (string) **required**
  - `addressID` (string) **required**
  - `building` (string) **required**
  - `flat` (string)
  - `floor` (integer)
  - `corps` (string)
  - `service` (string) **required**
  - `countryId` (string)
  - `regionDescr` (string)
  - `districtDescr` (string)
  - `cityDescr` (string)
  - `addressDescr` (string)
  - `notation` (string)
  - `branchIdExternal` (string)
- `placesItems` (array<object>)
  - `quantity` (integer) **required**
  - `placeWeight` (number) **required**
  - `weight` (number)
  - `placeVolume` (number) **required**
  - `volume` (number)
  - `insurance` (number)
  - `packID` (string)
  - `length` (integer)
  - `width` (integer)
  - `height` (integer)
  - `pallet` (boolean)
  - `wheels` (string)
  - `size` (string)
  - `formatID` (string)
- `specConditionsItems` (array<object>)
  - `conditionID` (string)
- `contentsItems` (array<object>)
  - `contentName` (string) **required**
  - `quantity` (integer) **required**
  - `weight` (number) **required**
  - `value` (number) **required**
  - `customsCode` (string)
  - `country` (string)
  - `size` (string)
  - `ean13` (string)
  - `gender` (string)
  - `valueReceiverCurrency` (string)
- `codPaymentsItems` (array<object>)
  - `agentId` (string) **required**
  - `cod` (number) **required**
- `goods` (array<object>)
  - `article` (string) **required**
  - `name` (string) **required**
  - `serialNumber` (string)
  - `weight` (number) **required**
  - `quantity` (integer) **required**
  - `price` (number) **required**
  - `length` (number)
  - `width` (number)
  - `height` (number)
- `cardForCOD` (object)
  - `number` (string) **required**
  - `ownername` (string)
  - `ownermobile` (string) **required**


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (object)
  - `parcelID` (string)
  - `AgentID` (string)
  - `barCode` (string)
  - `costServices` (number)
  - `estimatedDeliveryDate` (string)
  - `parcelNumber` (string) —  
  - `branchName` (string) —  
  - `branchCode` (string) —  
  - `branchAddressDetails` (string) —  
  - `deliveryType` (string) —  
  - `formatType` (string) —  
  - `totalPlaces` (integer) —  
  - `hikingServiceRoute` (string) —  
  - `mainServiceRoute` (string) —  
  - `receiverName` (string) —  
  - `receiverPhone` (string) —  
  - `receiverCity` (string) —  
  - `receiverDistrict` (string) —  
  - `receiverRegion` (string) —  
  - `receiverAddress` (string) —  
  - `receiverBuilding` (string) —  
  - `receiverFlat` (string) —  
  - `COD` (number) —  
  - `notation` (string) —  
  - `value` (number) —  

### `PUT /parcel/{parcelID}`

- path `parcelID` (string) required
Body:
- `parcelNumber` (string)
- `subAgent` (string)
- `notation` (string)
- `contractID` (string)
- `payType` (string) **required**
- `receiverPay` (boolean) **required**
- `COD` (number)
- `weight` (number)
- `sendingDate` (string)
- `info4Sticker` (boolean)
- `AgentID` (string)
- `orderNumber` (string)
- `barcode` (string)
- `promocode` (string)
- `expectedPickUpDate` (object)
  - `date` (string)
  - `timeFrom` (string)
  - `timeTo` (string)
- `expectedDeliveryDate` (object)
  - `date` (string)
  - `timeFrom` (string)
  - `timeTo` (string)
- `sender` (object)
  - `name` (string) **required**
  - `phone` (string) **required**
  - `zipCode` (string)
  - `branchID` (string) **required**
  - `addressID` (string) **required**
  - `building` (string) **required**
  - `flat` (string)
  - `floor` (integer)
  - `corps` (string)
  - `service` (string) **required**
  - `notation` (string)
  - `countryId` (string)
  - `cityDescr` (string)
- `receiver` (object)
  - `name` (string) **required**
  - `phone` (string) **required**
  - `zipCode` (string)
  - `branchID` (string) **required**
  - `addressID` (string) **required**
  - `building` (string) **required**
  - `flat` (string)
  - `floor` (integer)
  - `corps` (string)
  - `service` (string) **required**
  - `countryId` (string)
  - `regionDescr` (string)
  - `districtDescr` (string)
  - `cityDescr` (string)
  - `addressDescr` (string)
  - `notation` (string)
  - `branchIdExternal` (string)
- `placesItems` (array<object>)
  - `quantity` (integer) **required**
  - `placeWeight` (number) **required**
  - `weight` (number)
  - `placeVolume` (number) **required**
  - `volume` (number)
  - `insurance` (number)
  - `packID` (string)
  - `length` (integer)
  - `width` (integer)
  - `height` (integer)
  - `pallet` (boolean)
  - `wheels` (string)
  - `size` (string)
  - `formatID` (string)
- `specConditionsItems` (array<object>)
  - `conditionID` (string)
- `contentsItems` (array<object>)
  - `contentName` (string) **required**
  - `quantity` (integer) **required**
  - `weight` (number) **required**
  - `value` (number) **required**
  - `customsCode` (string)
  - `country` (string)
  - `size` (string)
  - `ean13` (string)
  - `gender` (string)
  - `valueReceiverCurrency` (string)
- `codPaymentsItems` (array<object>)
  - `agentId` (string) **required**
  - `cod` (number) **required**
- `goods` (array<object>)
  - `article` (string) **required**
  - `name` (string) **required**
  - `serialNumber` (string)
  - `weight` (number) **required**
  - `quantity` (integer) **required**
  - `price` (number) **required**
  - `length` (number)
  - `width` (number)
  - `height` (number)
- `cardForCOD` (object)
  - `number` (string) **required**
  - `ownername` (string)
  - `ownermobile` (string) **required**


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (object)
  - `parcelID` (string)
  - `barCode` (string)
  - `costOfServices` (number)
  - `estimatedDeliveryDate` (string)

### `DELETE /parcel/{parcelID}/{contractID}`

- path `parcelID` (string) required
- path `contractID` (string)
Body:
- (free-form)


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (object)

### `GET /parcelsList/{dateFrom}`

- path `dateFrom` (string) required

Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `parcelID` (string)
  - `parcelNumber` (string)
  - `вarCode` (string)
  - `registerID` (string)
  - `registerType` (string)

### `POST /calculate`

Body:
- `sendingDate` (string)
- `contractID` (string)
- `COD` (number)
- `promocode` (string)
- `sender` (object)
  - `branchID` (string) **required**
  - `cityID` (string) **required**
  - `floor` (integer)
  - `service` (string) **required**
- `receiver` (object)
  - `countryID` (string)
  - `branchID` (string) **required**
  - `cityID` (string) **required**
  - `floor` (integer)
  - `service` (string) **required**
- `specConditionsItems` (array<object>)
  - `conditionID` (string)
- `placesItems` (array<object>)
  - `quantity` (integer) **required**
  - `weight` (number) **required**
  - `volume` (number)
  - `insurance` (number)
  - `length` (integer)
  - `width` (integer)
  - `height` (integer)
  - `wheels` (string)


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `costServices` (string)
  - `estimatedDeliveryDate` (string)
  - `possibleDeliveryDates` (array<object>)
    - `deliveryDate` (string)

### `GET /orderDateInfo/{streetID}`

- path `streetID` (string) required

Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
  - `errorCode` (string)
- `result` (array<object>)
  - `date` (string)
  - `isAvailable` (boolean)

### `GET /specConditions`


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `conditionID` (string)
  - `conditionDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)

### `POST /LockParcel`

Body:
- `ClientUID` (string)
- `ParcelUID` (string)
- `ClientsShipmentRef` (string) **required**
- `AppName` (string)
- `Notation` (string)


### `POST /UnlockParcel`

Body:
- `ClientUID` (string)
- `ClientsShipmentRef` (string) **required**
- `ParcelUID` (string)
- `AppName` (string)
- `Notation` (string)


### `GET /tracking/{trackNumber}`

- path `trackNumber` (string) required

Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `parcelNumber` (string)
  - `barCode` (string)
  - `eventDateTime` (string)
  - `eventCode` (integer)
  - `eventCodeUPU` (string) — event Code.  UPU standard
  - `eventPlaces` (string)
  - `eventCountryDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `eventCityDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `eventDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `eventDetailDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)

### `GET /trackingDelivered/{dateFrom}/{dateTo}/{page}`

- path `dateFrom` (string) required
- path `dateTo` (string) required
- path `page` (integer) required

Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `parcelNumber` (string)
  - `barCode` (string)
  - `eventDateTime` (string)
  - `eventCountryDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `eventCityDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)

### `GET /trackingByDate/{searchDate}`

- path `searchDate` (string) required

Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `parcelNumber` (string)
  - `barCode` (string)
  - `eventDateTime` (string)
  - `eventCode` (integer)
  - `eventCodeUPU` (string) — event Code.  UPU standard
  - `eventCountryDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `eventCityDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `eventDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `eventDetailDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)

### `GET /parcelInfoTracking/{parcelID}`

- path `parcelID` (string) required

Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
  - `errorCode` (string)
- `result` (array<object>)
  - `parcelID` (string)
  - `parcelIDref` (string)
  - `parcelNumber` (string)
  - `barCode` (string)
  - `PDD` (string)
  - `JIT0` (string)
  - `sender` (object)
    - `name` (string)
    - `phone` (string)
    - `cityUA` (string)
    - `paymentMethods` (array<object>)
      - `uid` (string)
      - `nameUkr` (string)
  - `receiver` (object)
    - `name` (string)
    - `phone` (string)
    - `cityUA` (string)
    - `paymentMethods` (array<object>)
      - `uid` (string)
      - `nameUkr` (string)
  - `DetailingParcelItems` (array<object>)
    - `formatName` (string)
    - `weight` (number)
    - `insurance` (number)
  - `OSM_ID` (string)
  - `InboundRestriction` (boolean)
  - `InboundRestrictionStartDate` (string)
  - `InboundRestrictionEndDate` (string)
  - `FactDeliveryDate` (string)

### `GET /trackingByPeriod/{dateFrom}/{dateTo}`

- path `dateFrom` (string) required
- path `dateTo` (string) required

Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `parcelNumber` (string)
  - `barCode` (string)
  - `eventDateTime` (string)
  - `eventCode` (integer)
  - `eventCodeUPU` (string) — event Code.  UPU standard
  - `eventCountryDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `eventCityDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `eventDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)
  - `eventDetailDescr` (object)
    - `descrUA` (string)
    - `descrRU` (string)
    - `descrEN` (string)

### `GET /availableTimeSlots`

- query `cityID` (string)
- query `streetID` (string)
- query `type` (string) required

Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
  - `errorCode` (string)
- `result` (object)
  - `zone` (string)
  - `availableTimeSlots` (array<object>)
    - `ID` (string)
    - `type` (string)
    - `timeFrom` (string)
    - `timeTo` (string)
    - `availableToday` (boolean)
  - `availableDates` (array<object>)
    - `date` (string)
    - `isAvailable` (boolean)

### `POST /registerBranch`

Body:
- `notation` (string)
- `contractID` (string)
- `parcelsItems` (array<object>)
  - `parcelID` (string) **required**


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (object)
  - `registerID` (string)
  - `registerNumber` (string)
  - `Not_added_to_registry` (array<string>)

### `PUT /registerBranch/{registerID}`

- path `registerID` (string) required
Body:
- `notation` (string)
- `contractID` (string)
- `parcelsItems` (array<object>)
  - `parcelID` (string) **required**


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (object)
  - `registerID` (string)
  - `registerNumber` (string)

### `DELETE /registerBranch/{registerID}`

- path `registerID` (string) required
Body:
- (free-form)


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (object)

### `POST /registerPickup`

Body:
- `notation` (string)
- `contractID` (string)
- `payType` (string) **required**
- `receiverPay` (boolean)
- `multiParcelPickup` (boolean)
- `expectedPickUpDate` (object)
  - `date` (string) **required**
  - `timeFrom` (string) **required**
  - `timeTo` (string) **required**
- `sender` (object)
  - `name` (string) **required**
  - `phone` (string) **required**
  - `addressID` (string) **required**
  - `building` (string) **required**
  - `flat` (string)
  - `floor` (string)
- `parcelsItems` (array<object>)
  - `parcelID` (string) **required**


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (object)
  - `registerID` (string)
  - `registerNumber` (string)
  - `pickUpDate` (string)
  - `multiParcelPickup` (boolean)
  - `multiParcelPickupCost` (number)
  - `parcelsWithPostedMultiPickup` (array<string>)
  - `parcelsWithPostedPickup` (array<string>)

### `PUT /registerPickup/{registerID}`

- path `registerID` (string) required
Body:
- `notation` (string)
- `contractID` (string)
- `Edit` (boolean)
- `payType` (string) **required**
- `receiverPay` (boolean) **required**
- `expectedPickUpDate` (object)
  - `date` (string) **required**
  - `timeFrom` (string) **required**
  - `timeTo` (string) **required**
- `sender` (object)
  - `name` (string) **required**
  - `phone` (string) **required**
  - `addressID` (string) **required**
  - `building` (string) **required**
  - `flat` (string)
  - `floor` (string)
- `parcelsItems` (array<object>)
  - `parcelID` (string) **required**


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (object)
  - `registerID` (string)
  - `registerNumber` (string)
  - `pickUpDate` (string)

### `DELETE /registerPickup/{registerID}`

- path `registerID` (string) required
Body:
- (free-form)


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (object)

### `GET /registersList/{dateFrom}`

- path `dateFrom` (string) required

Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `registerID` (string)
  - `registerType` (string)
  - `parcelQty` (integer)

### `POST /parcelReturn_new`

Body:
- `parcelID` (string)
- `reasonID` (string)


Response 200:
- `doсID` (string)
- `doсIDref` (string)
- `doсNumber` (string)

### `GET /parcelReturnReasons`


Response 200:
- `status` (string) —  
- `info` (object)
  - `fieldName` (string) —  
  - `message` (string) —  
  - `messageDetails` (string) —  
- `result` (array<object>)
  - `name` (string) —  
  - `nameUA` (string) —  
  - `nameRU` (string) —  
  - `nameEN` (string) —  
  - `uuid` (string) —  

### `GET /contractClientInfo/{contractID}`

- path `contractID` (string) required

Response 200:
- `contractID` (string) **required**
- `contract` (string) **required**
- `number` (string) **required**
- `edrpou` (string) **required**
- `allowedCOD` (boolean) **required**
- `date` (string) **required**
- `dateTo` (string) **required**
- `deleted` (boolean) **required**
- `client` (string) **required**
- `clientID` (string) **required**
- `clientFullName` (string) **required**
- `phone` (string) **required** — phone
- `eMail` (string) **required** — eMail
- `client_code` (string) **required** — client_code
- `client_country` (string) **required** — client_country
- `client_countryID` (string) **required** — client_countryID
- `client_region` (string) **required** — client_region
- `client_regionID` (string) **required** — client_regionID
- `client_area` (string) **required** — client_area
- `client_areaID` (string) **required** — client_areaID
- `client_street` (string) **required** — client_street
- `client_streetID` (string) **required** — client_streetID
- `client_cityID` (string) **required** — client_cityID
- `client_city` (string) **required** — client_city
- `client_building` (string) **required** — client_building
- `client_flat` (string) **required** — client_flat
- `client_postalCode` (string) **required** — client_postalCode
- `client_mainCounterparty` (string) **required** — client_mainCounterparty
- `client_mainCounterpartyID` (string) **required** — client_mainCounterpartyID
- `client_mainCounterparty_edrpou` (string) **required** — client_mainCounterparty_edrpou
- `client_mainCounterpartySel` (string)
- `client_mainCounterpartySelID` (string)
- `contract_term` (string) **required**
- `ContractSupportManager` (string)
- `ContractSupportManagerID` (string)
- `ContractAttractionManager` (string)
- `ContractAttractionManagerID` (string)

### `GET /CheckPhoneOnParcel/{barCode}/{phoneCheck}`

- path `barCode` (string) required
- path `phoneCheck` (string) required

Response 200:
- `PhoneCorrespondsParcel` (boolean)
- `phone` (string)
- `parcel` (string) — parcel

### `POST /contract_validation_check`

Body:
- `ContractID` (string) **required**
- `AgentID` (string)


Response 200:
- `info` (object)
  - `fieldName` (string) —  
  - `message` (string) —  
  - `messageDetails` (string) —  
- `result` (object)
  - `status` (string) —  
  - `text` (string) —  

### `GET /banners`


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
- `result` (array<object>)
  - `url` (object)
    - `UA` (string)
    - `EN` (string)
    - `RU` (string)
  - `file` (object)
    - `UA` (string)
    - `EN` (string)
    - `RU` (string)

### `GET /print/cn23Form/{printValue}/{phone}`

- path `printValue` (string) required
- path `phone` (string) required

### `GET /print/declarationForm/{printValue}/{phone}/{contentType}`

- path `printValue` (string) required
- path `phone` (string) required
- path `contentType` (string) required

### `POST /changingParcelBySender`

Body:
- `parcelID` (string)
- `senderPhone` (string)
- `reciever` (string)
- `recieverPhone` (string)
- `COD` (number)
- `NumberCardForCOD` (string)


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
  - `errorCode` (string)
- `result` (object)
  - `Success` (boolean)
  - `DocuentNumber` (string)
  - `SMS_sended` (boolean)

### `POST /calculateExportB2C`

Body:
- `receiver` (object)
  - `service` (string)
  - `countryID` (string) **required**
  - `regionID` (string)
  - `cityID` (string)
- `ioss` (boolean)
- `contractID` (string)
- `sendingDate` (string)
- `placesItems` (array<object>)
  - `quantity` (integer)
  - `placeWeight` (number)
  - `weight` (number)
  - `placeVolume` (number)
  - `volume` (number)
  - `insurance` (number)
  - `length` (number)
  - `width` (number)
  - `height` (number)
  - `formatID` (string)


Response 200:
- `status` (string)
- `info` (object)
  - `fieldName` (string)
  - `message` (string)
  - `messageDetails` (string)
  - `errorCode` (string)
- `result` (object)
  - `Success` (boolean)
  - `Message` (string)
  - `Tariff` (number)
  - `Currency` (string)
  - `CurrencyName` (string)
  - `PriceSource` (string)
  - `Formula` (string)
  - `CountryGUID` (string)
  - `CountryCode` (integer)
  - `CountryName` (string)
  - `CityGUID` (string)
  - `CityCode` (string)
  - `CityName` (string)
  - `AgentGUID` (string)
  - `AgentCode` (string)
  - `AgentName` (string)
  - `ContractGUID` (string)
  - `ContractCode` (string)
  - `ContractName` (string)
  - `ServiceType` (string)
  - `ServiceTypeName` (string)
  - `PlacesCount` (integer)
  - `InputWeight` (number)
  - `InputVolumeCm` (number)
  - `InputVolumeM3` (number)
  - `InputLengthCm` (number)
  - `InputWidthCm` (number)
  - `InputHeightCm` (number)
  - `VolumeCalculatedByDimensions` (boolean)
  - `VolumeWeight` (number)
  - `CalculatedWeight` (number)
  - `UsedVolumeWeight` (boolean)
  - `IOSS` (string)
  - `CalculationDate` (string)
  - `CalculationDateFormatted` (string)
  - `PriceDependsOnCity` (boolean)
  - `UsedCityTariff` (boolean)
  - `UsedAgentTariff` (boolean)
  - `UsedDefaultTariff` (boolean)
  - `RegionGUID` (string)
  - `RegionName` (string)
  - `ZoneGUID` (string)
  - `ZoneName` (string)
  - `UsedZoneTariff` (boolean)

