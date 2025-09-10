import '@testing-library/jest-dom';
import React from 'react';

// Since we're no longer using WordPress components, we don't need to mock them
// The component now uses native HTML elements with WPMU DEV Shared UI classes

// Mock WordPress element
jest.mock('@wordpress/element', () => ({
    ...jest.requireActual('react'),
    createRoot: jest.fn((container) => ({
        render: jest.fn(),
    })),
    render: jest.fn(),
    StrictMode: ({ children }) => children,
    createInterpolateElement: jest.fn((text, elements) => text),
}));

// Mock WordPress i18n
jest.mock('@wordpress/i18n', () => ({
    __: (text) => text,
    _x: (text) => text,
    _n: (single, plural, number) => number === 1 ? single : plural,
    sprintf: (format, ...args) => format.replace(/%s/g, () => args.shift()),
}));

// Mock WordPress API fetch
jest.mock('@wordpress/api-fetch', () => jest.fn());

// Mock window.wpmudevDriveTest
global.window.wpmudevDriveTest = {
    dom_element_id: 'wpmudev-drive-test',
    authStatus: false,
    hasCredentials: false,
    redirectUri: 'http://localhost/wp-json/wpmudev/v1/drive/callback',
    nonce: 'test-nonce',
};

// Mock document.getElementById
const originalGetElementById = document.getElementById;
document.getElementById = jest.fn((id) => {
    if (id === 'wpmudev-drive-test') {
        return document.createElement('div');
    }
    return originalGetElementById.call(document, id);
});

// Mock URL methods for file download tests
global.URL.createObjectURL = jest.fn(() => 'blob:test-url');
global.URL.revokeObjectURL = jest.fn();

// Mock console methods to reduce noise in tests
global.console = {
    ...console,
    error: jest.fn(),
    warn: jest.fn(),
    log: jest.fn(),
};