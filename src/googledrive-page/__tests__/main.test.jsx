import React from 'react';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import apiFetch from '@wordpress/api-fetch';

// Mock WordPress dependencies
jest.mock('@wordpress/api-fetch');
jest.mock('@wordpress/i18n', () => ({
    __: (text) => text,
}));

// Mock the main component by importing it after mocks are set up
let WPMUDEV_DriveTest;

describe('WPMUDEV_DriveTest Component', () => {
    beforeEach(() => {
        // Reset mocks
        jest.clearAllMocks();
        apiFetch.mockClear();
        
        // Mock window globals
        global.window.wpmudevDriveTest = {
            dom_element_id: 'wpmudev-drive-test',
            authStatus: false,
            hasCredentials: false,
            redirectUri: 'http://localhost/wp-json/wpmudev/v1/drive/callback',
        };

        // Import component after mocks are set up
        delete require.cache[require.resolve('../GoogleDriveApp.jsx')];
        WPMUDEV_DriveTest = require('../GoogleDriveApp.jsx').default;
    });

    describe('Credentials Management', () => {
        test('renders credentials form when no credentials are saved', () => {
            render(<WPMUDEV_DriveTest />);
            
            expect(screen.getByText('Set Google Drive Credentials')).toBeInTheDocument();
            expect(screen.getByPlaceholderText('Enter your Google Client ID')).toBeInTheDocument();
            expect(screen.getByPlaceholderText('Enter your Google Client Secret')).toBeInTheDocument();
            expect(screen.getByRole('button', { name: 'Save Credentials' })).toBeInTheDocument();
        });

        test('shows validation error when saving empty credentials', async () => {
            render(<WPMUDEV_DriveTest />);
            
            const saveButton = screen.getByRole('button', { name: 'Save Credentials' });
            fireEvent.click(saveButton);

            await waitFor(() => {
                expect(screen.getByText('Please fill in both Client ID and Client Secret.')).toBeInTheDocument();
            });
        });

        test('calls API when saving valid credentials', async () => {
            apiFetch.mockResolvedValue({ success: true });
            
            render(<WPMUDEV_DriveTest />);
            
            const clientIdInput = screen.getByPlaceholderText('Enter your Google Client ID');
            const clientSecretInput = screen.getByPlaceholderText('Enter your Google Client Secret');
            const saveButton = screen.getByRole('button', { name: 'Save Credentials' });

            fireEvent.change(clientIdInput, { target: { value: 'test-client-id' } });
            fireEvent.change(clientSecretInput, { target: { value: 'test-client-secret' } });
            fireEvent.click(saveButton);

            await waitFor(() => {
                expect(apiFetch).toHaveBeenCalledWith({
                    path: '/wpmudev/v1/drive/save-credentials',
                    method: 'POST',
                    data: {
                        client_id: 'test-client-id',
                        client_secret: 'test-client-secret',
                    },
                });
            });
        });

        test('handles API error when saving credentials', async () => {
            apiFetch.mockRejectedValue(new Error('API Error'));
            
            render(<WPMUDEV_DriveTest />);
            
            const clientIdInput = screen.getByPlaceholderText('Enter your Google Client ID');
            const clientSecretInput = screen.getByPlaceholderText('Enter your Google Client Secret');
            const saveButton = screen.getByRole('button', { name: 'Save Credentials' });

            fireEvent.change(clientIdInput, { target: { value: 'test-client-id' } });
            fireEvent.change(clientSecretInput, { target: { value: 'test-client-secret' } });
            fireEvent.click(saveButton);

            await waitFor(() => {
                expect(screen.getByText('API Error')).toBeInTheDocument();
            });
        });
    });

    describe('Authentication Flow', () => {
        beforeEach(() => {
            global.window.wpmudevDriveTest.hasCredentials = true;
        });

        test('renders authentication section when credentials exist but not authenticated', () => {
            render(<WPMUDEV_DriveTest />);
            
            expect(screen.getByRole('heading', { name: 'Authenticate with Google Drive' })).toBeInTheDocument();
            expect(screen.getByRole('button', { name: 'Authenticate with Google Drive' })).toBeInTheDocument();
            expect(screen.getByRole('button', { name: 'Change Credentials' })).toBeInTheDocument();
        });

        test('starts authentication flow when button is clicked', async () => {
            apiFetch.mockResolvedValue({ 
                success: true, 
                auth_url: 'https://accounts.google.com/oauth/authorize?...' 
            });
            
            // Mock window.location.href
            delete window.location;
            window.location = { href: '' };
            
            render(<WPMUDEV_DriveTest />);
            
            const authButton = screen.getByRole('button', { name: 'Authenticate with Google Drive' });
            fireEvent.click(authButton);

            await waitFor(() => {
                expect(apiFetch).toHaveBeenCalledWith({
                    path: '/wpmudev/v1/drive/auth',
                    method: 'POST',
                });
            });
        });

        test('handles authentication API error', async () => {
            apiFetch.mockRejectedValue(new Error('Auth Error'));
            
            render(<WPMUDEV_DriveTest />);
            
            const authButton = screen.getByRole('button', { name: 'Authenticate with Google Drive' });
            fireEvent.click(authButton);

            await waitFor(() => {
                expect(screen.getByText('Auth Error')).toBeInTheDocument();
            });
        });
    });

    describe('File Operations', () => {
        beforeEach(() => {
            global.window.wpmudevDriveTest.hasCredentials = true;
            global.window.wpmudevDriveTest.authStatus = true;
        });

        test('renders file operations when authenticated', () => {
            render(<WPMUDEV_DriveTest />);
            
            expect(screen.getByText('Upload File to Drive')).toBeInTheDocument();
            expect(screen.getByText('Create New Folder')).toBeInTheDocument();
            expect(screen.getByText('Your Drive Files')).toBeInTheDocument();
        });

        test('loads files on mount when authenticated', async () => {
            apiFetch.mockResolvedValue({ 
                success: true, 
                files: [
                    { id: '1', name: 'test.txt', mimeType: 'text/plain', size: 1024, modifiedTime: '2023-01-01T00:00:00Z' }
                ]
            });
            
            render(<WPMUDEV_DriveTest />);

            await waitFor(() => {
                expect(apiFetch).toHaveBeenCalledWith({
                    path: '/wpmudev/v1/drive/files',
                    method: 'GET',
                });
            });
        });

        test('handles file upload', async () => {
            apiFetch.mockResolvedValue({ 
                success: true, 
                file: { id: '1', name: 'test.txt' }
            });
            
            render(<WPMUDEV_DriveTest />);
            
            // Wait for loading to finish
            await waitFor(() => {
                expect(screen.queryByText('Loading...')).not.toBeInTheDocument();
            });
            
            const fileInput = document.querySelector('#drive-file-input');
            const uploadButton = screen.getByRole('button', { name: 'Upload to Drive' });

            // Create a mock file
            const file = new File(['test content'], 'test.txt', { type: 'text/plain' });
            
            // Mock the file input change
            Object.defineProperty(fileInput, 'files', {
                value: [file],
                writable: false,
            });
            
            fireEvent.change(fileInput);
            fireEvent.click(uploadButton);

            await waitFor(() => {
                expect(apiFetch).toHaveBeenCalledWith({
                    path: '/wpmudev/v1/drive/upload',
                    method: 'POST',
                    body: expect.any(FormData),
                });
            });
        });

        test('handles folder creation', async () => {
            apiFetch.mockResolvedValue({ 
                success: true, 
                folder: { id: '1', name: 'Test Folder' }
            });
            
            render(<WPMUDEV_DriveTest />);
            
            const folderInput = screen.getByPlaceholderText('Enter folder name');
            const createButton = screen.getByRole('button', { name: 'Create Folder' });

            fireEvent.change(folderInput, { target: { value: 'Test Folder' } });
            fireEvent.click(createButton);

            await waitFor(() => {
                expect(apiFetch).toHaveBeenCalledWith({
                    path: '/wpmudev/v1/drive/create-folder',
                    method: 'POST',
                    data: {
                        name: 'Test Folder',
                    },
                });
            });
        });

        test('handles file download', async () => {
            apiFetch.mockResolvedValue({ 
                success: true, 
                content: 'dGVzdCBjb250ZW50', // base64 for 'test content'
                filename: 'test.txt',
                mimeType: 'text/plain'
            });

            // Mock URL.createObjectURL and related methods
            global.URL.createObjectURL = jest.fn(() => 'blob:test-url');
            global.URL.revokeObjectURL = jest.fn();
            
            // Mock document.createElement and appendChild/removeChild
            const mockLink = {
                href: '',
                download: '',
                click: jest.fn(),
            };
            jest.spyOn(document, 'createElement').mockReturnValue(mockLink);
            jest.spyOn(document.body, 'appendChild').mockImplementation(() => {});
            jest.spyOn(document.body, 'removeChild').mockImplementation(() => {});
            
            render(<WPMUDEV_DriveTest />);
            
            // First load files to get download buttons
            apiFetch.mockResolvedValueOnce({ 
                success: true, 
                files: [
                    { id: '1', name: 'test.txt', mimeType: 'text/plain', webViewLink: 'https://drive.google.com/file/d/1' }
                ]
            });
            
            const refreshButton = screen.getByRole('button', { name: 'Refresh Files' });
            fireEvent.click(refreshButton);

            await waitFor(() => {
                expect(screen.getByText('test.txt')).toBeInTheDocument();
            });

            // Now test download
            apiFetch.mockResolvedValueOnce({ 
                success: true, 
                content: 'dGVzdCBjb250ZW50',
                filename: 'test.txt',
                mimeType: 'text/plain'
            });

            const downloadButton = screen.getByRole('button', { name: 'Download' });
            fireEvent.click(downloadButton);

            await waitFor(() => {
                expect(apiFetch).toHaveBeenCalledWith({
                    path: '/wpmudev/v1/drive/download?file_id=1',
                    method: 'GET',
                });
            });
        });
    });

    describe('Error Handling', () => {
        test('handles authentication expiry during file operations', async () => {
            global.window.wpmudevDriveTest.hasCredentials = true;
            global.window.wpmudevDriveTest.authStatus = true;
            
            apiFetch.mockRejectedValue({ code: 'unauthorized', message: 'Token expired' });
            
            render(<WPMUDEV_DriveTest />);
            
            const refreshButton = screen.getByRole('button', { name: 'Refresh Files' });
            fireEvent.click(refreshButton);

            await waitFor(() => {
                expect(screen.getByText('Authentication expired. Please re-authenticate with Google Drive.')).toBeInTheDocument();
            });
        });

        test('shows loading states during operations', async () => {
            global.window.wpmudevDriveTest.hasCredentials = true;
            
            // Mock a delayed response
            apiFetch.mockImplementation(() => new Promise(resolve => setTimeout(() => resolve({ success: true }), 100)));
            
            render(<WPMUDEV_DriveTest />);
            
            const authButton = screen.getByRole('button', { name: 'Authenticate with Google Drive' });
            fireEvent.click(authButton);

            // Check that button shows loading state
            expect(authButton).toBeDisabled();
        });
    });

    describe('Notice System', () => {
        test('displays and dismisses notices', async () => {
            render(<WPMUDEV_DriveTest />);
            
            // Trigger an error to show a notice
            const saveButton = screen.getByRole('button', { name: 'Save Credentials' });
            fireEvent.click(saveButton);

            await waitFor(() => {
                expect(screen.getByText('Please fill in both Client ID and Client Secret.')).toBeInTheDocument();
            });

            // Find and click the dismiss button
            const dismissButton = screen.getByRole('button', { name: /dismiss/i });
            fireEvent.click(dismissButton);

            await waitFor(() => {
                expect(screen.queryByText('Please fill in both Client ID and Client Secret.')).not.toBeInTheDocument();
            });
        });

        test('auto-dismisses notices after timeout', async () => {
            jest.useFakeTimers();
            
            render(<WPMUDEV_DriveTest />);
            
            // Trigger an error to show a notice
            const saveButton = screen.getByRole('button', { name: 'Save Credentials' });
            fireEvent.click(saveButton);

            await waitFor(() => {
                expect(screen.getByText('Please fill in both Client ID and Client Secret.')).toBeInTheDocument();
            });

            // Fast-forward time
            jest.advanceTimersByTime(5000);

            await waitFor(() => {
                expect(screen.queryByText('Please fill in both Client ID and Client Secret.')).not.toBeInTheDocument();
            });

            jest.useRealTimers();
        });
    });
});