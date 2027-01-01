import assert from 'node:assert/strict';
import {randomUUID} from 'node:crypto';

const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

export async function checkOpenApi(base, spec) {
    const {schemas, parameters} = spec.components;
    const reservePath = '/v1/reservations';
    const itemPath = reservePath + '/{id}';
    const availabilityPath = '/v1/tables/availability';
    const create = spec.paths[reservePath].post;
    const view = spec.paths[itemPath].get;
    const cancel = spec.paths[itemPath + '/cancel'].post;
    const availability = spec.paths[availabilityPath].get;

    function resolve(ref) {
        assert.ok(ref.startsWith('#/components/'), ref);
        const value = ref.slice(2).split('/').reduce((node, key) => node?.[key], spec);
        assert.ok(value, ref);
        return value;
    }

    function documented(operation, code) {
        const response = operation.responses[code];
        assert.ok(response, operation.operationId + ' ' + code);
        return response.$ref ? resolve(response.$ref) : response;
    }

    function media(operation, code) {
        return documented(operation, code).content['application/json'];
    }

    function examples({example, examples}) {
        return examples ? Object.values(examples).map(item => item.value) : [example];
    }

    // У ошибок 422 общая схема дополнена перечнем кодов конкретной операции.
    function errorCodes({schema}) {
        const [error, details] = schema.allOf;
        assert.equal(error.$ref, '#/components/schemas/Error');
        return details.properties.code.enum;
    }

    assert.equal(Object.keys(spec.paths).length, 4);
    assert.equal(create.responses[200], undefined);
    assert.match(spec.info.description, /405.*Allow.*HEAD/);
    assert.match(spec.info.description, /X-Request-Id/);
    for (const [, ref] of JSON.stringify(spec).matchAll(/"\$ref":"([^"]+)"/g)) resolve(ref);
    const tags = spec.tags.map(tag => tag.name);
    for (const [operation, name, codes] of [
        [create, 'createReservation', [201, 400, 404, 409, 415, 422]],
        [view, 'getReservation', [200, 404, 422]],
        [cancel, 'cancelReservation', [200, 404, 409, 422]],
        [availability, 'getTableAvailability', [200, 422]],
    ]) {
        assert.equal(operation.operationId, name);
        assert.equal(operation.responses[503].$ref, '#/components/responses/ServiceUnavailable');
        assert.ok(operation.tags.length && operation.tags.every(tag => tags.includes(tag)));
        assert.ok(operation.parameters.some(p => p.$ref === '#/components/parameters/Run'));
        for (const code of [...codes, 429, 500, 502, 503, 504]) {
            const content = media(operation, code);
            const {schema} = content;
            if (code >= 400) {
                if (code === 422) {
                    const expected = operation === create
                        ? ['booking_not_allowed', 'idempotency_key_mismatch', 'validation_failed']
                        : ['validation_failed'];
                    assert.deepEqual([...errorCodes(content)].sort(), expected, name);
                    assert.deepEqual(examples(content).map(item => item.code).sort(), expected, name);
                } else {
                    assert.equal(schema.$ref, '#/components/schemas/Error');
                }
                for (const example of examples(content)) {
                    assert.deepEqual(Object.keys(example).sort(), ['code', 'error']);
                    assert.equal(typeof example.error, 'string');
                    assert.match(example.code, /^[a-z_]+$/);
                }
            } else if (operation !== availability) {
                assert.equal(schema.$ref, '#/components/schemas/Reservation');
            }
        }
    }
    for (const operation of [view, cancel]) {
        assert.ok(operation.parameters.some(p => p.$ref === '#/components/parameters/ReservationId'));
        assert.equal(operation.requestBody, undefined);
    }
    for (const [param, location, name] of [[parameters.Run, 'header', 'X-Demo-Run'], [parameters.ReservationId, 'path', 'id']]) {
        assert.equal(param.in, location);
        assert.equal(param.name, name);
        assert.equal(param.required, true);
        assert.equal(param.schema.format, 'uuid');
        assert.match(param.example, uuid);
    }
    const keyHeader = create.parameters.find(p => p.name === 'Idempotency-Key');
    assert.equal(keyHeader.in, 'header');
    assert.equal(keyHeader.required, false);
    assert.equal(keyHeader.schema.type, 'string');
    assert.equal(keyHeader.schema.format, 'uuid');
    assert.equal(create.requestBody.required, true);
    assert.equal(create.requestBody.content['application/json'].schema.$ref, '#/components/schemas/Reserve');
    assert.deepEqual(schemas.Error.required, ['error', 'code']);
    assert.equal(schemas.Error.properties.error.type, 'string');
    const result = schemas.Reservation;
    const keys = ['channel', 'end', 'id', 'restaurantId', 'start', 'status', 'tableId'];
    assert.equal(result.type, 'object');
    assert.equal(result.allOf, undefined);
    assert.deepEqual([...result.required].sort(), keys);
    assert.deepEqual(Object.keys(result.properties).sort(), keys);
    assert.equal(result.properties.id.format, 'uuid');
    assert.deepEqual([...result.properties.status.enum].sort(), ['active', 'cancelled']);
    assert.deepEqual([...result.properties.channel.enum].sort(), ['app', 'web']);
    assert.equal(media(availability, 200).schema.$ref, '#/components/schemas/Availability');
    assert.equal(schemas.Availability.type, 'object');
    assert.deepEqual(schemas.Availability.required, ['tableIds']);
    assert.deepEqual(Object.keys(schemas.Availability.properties), ['tableIds']);
    assert.equal(schemas.Availability.properties.tableIds.type, 'array');
    assert.equal(schemas.Availability.properties.tableIds.items.type, 'integer');
    const query = availability.parameters.filter(p => p.in === 'query');
    const reserve = schemas.Reserve;
    assert.deepEqual([...reserve.required].sort(), ['channel', 'end', 'restaurantId', 'start', 'tableId']);
    assert.deepEqual([...reserve.properties.channel.enum].sort(), ['app', 'web']);
    assert.deepEqual(query.map(p => p.name).sort(), ['end', 'restaurantId', 'start']);
    assert.ok(query.every(p => p.required));
    const fields = Object.fromEntries(query.map(p => [p.name, p.schema]));
    for (const schema of [reserve.properties.tableId, reserve.properties.restaurantId, result.properties.tableId, result.properties.restaurantId, fields.restaurantId]) {
        assert.equal(schema.type, 'integer');
        assert.equal(schema.minimum, 1);
        assert.equal(schema.maximum, 2147483647);
    }
    for (const schema of [reserve.properties.start, reserve.properties.end, result.properties.start, result.properties.end, fields.start, fields.end]) {
        assert.equal(schema.type, 'string');
        assert.notEqual(schema.nullable, true);
        assert.equal(schema.format, 'date-time');
        assert.equal(schema.pattern, fields.start.pattern);
        const pattern = new RegExp(schema.pattern);
        assert.match(reserve.properties.start.example, pattern);
        assert.match(reserve.properties.end.example, pattern);
        assert.match('2035-01-01T18:00:00+14:00', pattern);
        assert.doesNotMatch('2035-01-01T18:00:00+14:01', pattern);
        assert.doesNotMatch('2035-01-01T18:00:00.001Z', pattern);
        assert.doesNotMatch('2035-01-01T18:00:00', pattern);
    }

    // Берём данные из Swagger и подставляем UUID, выданный API для этого запуска.
    const headers = {'X-Demo-Run': randomUUID(), 'Content-Type': 'application/json'};
    const payload = Object.fromEntries(Object.entries(reserve.properties).map(([name, field]) => [name, field.example]));
    const body = JSON.stringify(payload);
    const search = new URLSearchParams(query.map(p => [p.name, p.example]));

    async function check(operation, resource, code, options = {}, id) {
        const response = await fetch(base + resource, {headers, ...options, redirect: 'manual'});
        assert.equal(response.status, code, resource);
        assert.match(response.headers.get('content-type') ?? '', /^application\/json\b/);
        assert.equal(response.headers.get('cache-control'), 'no-store');
        assert.match(response.headers.get('x-request-id') ?? '', uuid);
        const actual = await response.json();
        const content = media(operation, code);
        const variants = examples(content);
        const expected = variants.length === 1 ? variants[0] : variants.find(item => item.code === actual.code);
        assert.ok(expected, operation.operationId + ' ' + code + ': undocumented code ' + actual.code);
        if (code === 422) assert.ok(errorCodes(content).includes(actual.code), actual.code);
        if (code < 300 && operation !== availability) {
            assert.equal(expected.id, parameters.ReservationId.example);
            assert.deepEqual(Object.keys(actual).sort(), keys);
            assert.match(actual.id, uuid);
            for (const name of keys) {
                const field = result.properties[name];
                if (field.type === 'integer') {
                    assert.ok(Number.isInteger(actual[name]));
                    assert.ok(actual[name] >= field.minimum && actual[name] <= field.maximum);
                } else {
                    assert.equal(typeof actual[name], field.type);
                }
                if (field.enum) assert.ok(field.enum.includes(actual[name]));
                if (field.pattern) assert.match(actual[name], new RegExp(field.pattern));
            }
        }
        if (code === 201) {
            id ??= actual.id;
        }
        assert.deepEqual(actual, id ? {...expected, id} : expected, operation.operationId);
        return actual;
    }

    await check(availability, availabilityPath + '?' + search, 200);
    const created = await check(create, reservePath, 201, {method: 'POST', body});
    const item = itemPath.replace('{id}', created.id);
    await check(view, item, 200, {}, created.id);
    await check(create, reservePath, 409, {method: 'POST', body});
    await check(cancel, item + '/cancel', 200, {method: 'POST'}, created.id);
    await check(availability, availabilityPath + '?' + search, 200);

    const keyed = {method: 'POST', headers: {...headers, [keyHeader.name]: randomUUID()}, body};
    const initial = await check(create, reservePath, 201, keyed);
    await check(create, reservePath, 201, keyed, initial.id);
    const invalid = await check(create, reservePath, 422, {...keyed, headers: {...headers, [keyHeader.name]: 'bad'}});
    assert.equal(invalid.code, 'validation_failed');
    const channel = reserve.properties.channel.enum.find(value => value !== payload.channel);
    const mismatch = await check(create, reservePath, 422, {...keyed, body: JSON.stringify({...payload, channel})});
    assert.equal(mismatch.code, 'idempotency_key_mismatch');
    const end = new Date(Date.parse(payload.start) + 15 * 60 * 1000).toISOString().replace('.000Z', 'Z');
    const notAllowed = await check(create, reservePath, 422, {method: 'POST', body: JSON.stringify({...payload, end})});
    assert.equal(notAllowed.code, 'booking_not_allowed');
    await check(cancel, reservePath + '/' + initial.id + '/cancel', 200, {method: 'POST'}, initial.id);

    await check(create, reservePath, 400, {method: 'POST', body: '{'});
    await check(create, reservePath, 415, {method: 'POST', headers: {}, body});
    await check(create, reservePath, 422, {method: 'POST', headers: {'Content-Type': 'application/json'}, body});
    await check(create, reservePath, 404, {method: 'POST', body: JSON.stringify({...payload, tableId: 999})});
    await check(availability, availabilityPath + '?' + search, 422, {headers: {}});
    await check(view, itemPath.replace('{id}', 'invalid'), 422);
    await check(cancel, itemPath.replace('{id}', 'invalid') + '/cancel', 422, {method: 'POST'});
    const missing = itemPath.replace('{id}', randomUUID());
    await check(view, missing, 404);
    await check(cancel, missing + '/cancel', 404, {method: 'POST'});
    console.log('OpenAPI OK: references, schemas, operation IDs, tags, request ID, 422 codes and HTTP examples');
}
