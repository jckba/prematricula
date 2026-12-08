import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';

const stored = new Map();
globalThis.localStorage = {
    getItem: key => stored.get(key) ?? null,
    setItem: (key, value) => stored.set(key, value),
    removeItem: key => stored.delete(key),
};
const { campusCode, saveCampusCode, clearCampusCode, contextualQuery } = await import('../../resources/js/campus-context.js');

beforeEach(() => { stored.clear(); clearCampusCode(); });

test('Central is the default and only the stable campus code is persisted', () => {
    assert.equal(campusCode(), 'CENTRAL');
    saveCampusCode('VALLE');
    assert.equal(campusCode(), 'VALLE');
    assert.deepEqual([...stored.values()], ['VALLE']);
});

test('invalid campus codes are rejected and clearing returns to Central', () => {
    assert.throws(() => saveCampusCode('UNKNOWN'), TypeError);
    saveCampusCode('VALLE');
    clearCampusCode();
    assert.equal(campusCode(), 'CENTRAL');
    assert.equal(stored.size, 0);
});

test('administrative campus is a query parameter, preserves filters, and overrides a stale filter', () => {
    assert.deepEqual(contextualQuery('/coordinator/students', { page: 3, estado: 'INACTIVO', campus: 'CENTRAL' }, 'VALLE'), {
        page: 3, estado: 'INACTIVO', campus: 'VALLE',
    });
    assert.deepEqual(contextualQuery('/academic-periods', { page: 2 }, 'VALLE'), { page: 2, campus: 'VALLE' });
});

test('student and shared curriculum endpoints do not receive administrative context', () => {
    for (const path of ['/student/pre-enrollments', '/courses', '/courses/1', '/coordinator/courses', '/coordinator/curriculum/validate']) {
        assert.deepEqual(contextualQuery(path, { page: 2 }, 'VALLE'), { page: 2 }, path);
    }
});
