import React from 'react';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import apiFetch from '@wordpress/api-fetch';

// Mock WordPress dependencies
jest.mock('@wordpress/api-fetch');
jest.mock('@wordpress/i18n', () => ({
    __: (text) => text,
}));

describe('Google Drive Integration Tests', () => {
    let WPMUDEV_DriveTest;

    beforeEach(() => {
        jest.clearAllMocks();
        apiFetch.mockClear();
        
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

    describe('Complete Workflow Integration', () => {
        test('complete workflow from credentials to file operations', async () => {
            // Mock URL.createObjectURL for download functionality
            global.URL.createObjectURL = jest.fn(() => 'blob:test-url');
            global.URL.revokeObjectURL = jest.fn();
            
            const mockLink = {
                href: '',
                download: '',
                click: jest.fn(),
            };
            jest.spyOn(document, 'createElement').mockReturnValue(mockLink);
            jest.spyOn(document.body, 'appendChild').mockImplementation(() => {});
            jest.spyOn(document.body, 'removeChild').mockImplementation(() => {});

            render(<WPMUDEV_DriveTest />);

            // Step 1: Save credentials
            expect(screen.getByText('Set Google Drive Credentials')).toBeInTheDocument();
            
            apiFetch.mockResolvedValueOnce({ success: true });
            
            const clientIdInput = screen.getByPlaceholderText('Enter your Google Client ID');
            const clientSecretInput = screen.getByPlaceholderText('Enter your Google Client Secret');
            const saveButton = screen.getByRole('button', { name: 'Save Credentials' });

            fireEvent.change(clientIdInput, { target: { value: 'test-client-id' } });
            fireEvent.change(clientSecretInput, { target: { value: 'test-client-secret' } });
            fireEvent.click(saveButton);

            await waitFor(() => {
                expect(screen.getByText('Credentials saved successfully!')).toBeInTheDocument();
            });

            // Step 2: Authenticate
            expect(screen.getByText('Authenticate with Google Drive')).toBeInTheDocument();
            
            apiFetch.mockResolvedValueOnce({ 
                success: true, 
                auth_url: 'https://accounts.google.com/oauth/authorize?...' 
            });
            
            delete window.location;
            window.location = { href: '' };
            
            const authButton = screen.getByRole('button', { name: 'Authenticate with Google Drive' });
            fireEvent.click(authButton);

            await waitFor(() => {
                expect(apiFetch).toHaveBeenCalledWith({
                    path: '/wpmudev/v1/drive/auth',
                    method: 'POST',
                });
            });

            // Simulate successful authentication by updating the component state
            global.window.wpmudevDriveTest.authStatus = true;
            
            // Re-render with authenticated state
            render(<WPMUDEV_DriveTest />);

            // Step 3: File operations should now be available
            expect(screen.getByText('Upload File to Drive')).toBeInTheDocument();
            expect(screen.getByText('Create New Folder')).toBeInTheDocument();
            expect(screen.getByText('Your Drive Files')).toBeInTheDocument();

            // Step 4: Load files
            apiFetch.mockResolvedValueOnce({ 
                success: true, 
                files: [
                    { 
                        id: '1', 
                        name: 'test.txt', 
                        mimeType: 'text/plain', 
                        size: 1024, 
                        modifiedTime: '2023-01-01T00:00:00Z',
                        webViewLink: 'https://drive.google.com/file/d/1'
                    }
                ]
            });

            const refreshButton = screen.getByRole('button', { name: 'Refresh Files' });
            fireEvent.click(refreshButton);

            await waitFor(() => {
                expect(screen.getByText('test.txt')).toBeInTheDocument();
                expect(screen.getByText('Files loaded successfully! (1 files found)')).toBeInTheDocument();
            });

            // Step 5: Create folder
            apiFetch.mockResolvedValueOnce({ 
                success: true, 
                folder: { id: '2', name: 'Test Folder' }
            });
            
            const folderInput = screen.getByPlaceholderText('Enter folder name');
            const createButton = screen.getByRole('button', { name: 'Create Folder' });

            fireEvent.change(folderInput, { target: { value: 'Test Folder' } });
            fireEvent.click(createButton);

            await waitFor(() => {
                expect(screen.getByText('Folder created successfully! "Test Folder"')).toBeInTheDocument();
            });

            // Step 6: Download file
            apiFetch.mockResolvedValueOnce({ 
                success: true, 
                content: 'dGVzdCBjb250ZW50', // base64 for 'test content'
                filename: 'test.txt',
                mimeType: 'text/plain'
            });

            const downloadButton = screen.getByRole('button', { name: 'Download' });
            fireEvent.click(downloadButton);

            await waitFor(() => {
                expect(screen.getByText('File downloaded successfully! "test.txt"')).toBeInTheDocument();
            });
        });

        test('handles authentication expiry during operations', async () => {
            // Start with authenticated state
            global.window.wpmudevDriveTest.hasCredentials = true;
            global.window.wpmudevDriveTest.authStatus = true;
            
            render(<WPMUDEV_DriveTest />);

            // Mock authentication expiry error
            apiFetch.mockRejectedValueOnce({ 
                code: 'unauthorized', 
                message: 'Token expired' 
            });

            const refreshButton = screen.getByRole('button', { name: 'Refresh Files' });
            fireEvent.click(refreshButton);

            await waitFor(() => {
                expect(screen.getByText('Authentication expired. Please re-authenticate with Google Drive.')).toBeInTheDocument();
            });

            // Should show authentication section again
            expect(screen.getByText('Authenticate with Google Drive')).toBeInTheDocument();
        });

        test('handles network errors gracefully', async () => {
            global.window.wpmudevDriveTest.hasCredentials = true;
            global.window.wpmudevDriveTest.authStatus = true;
            
            render(<WPMUDEV_DriveTest />);

            // Mock network error
            apiFetch.mockRejectedValueOnce(new Error('Network error'));

            const refreshButton = screen.getByRole('button', { name: 'Refresh Files' });
            fireEvent.click(refreshButton);

            await waitFor(() => {
                expect(screen.getByText('Network error')).toBeInTheDocument();
            });
        });

        test('handles file upload with progress', async () => {
            global.window.wpmudevDriveTest.hasCredentials = true;
            global.window.wpmudevDriveTest.authStatus = true;
            
            render(<WPMUDEV_DriveTest />);

            // Mock successful upload
            apiFetch.mockResolvedValueOnce({ 
                success: true, 
                file: { id: '1', name: 'test.txt' }
            });

            // Mock successful file list refresh after upload
            apiFetch.mockResolvedValueOnce({ 
                success: true, 
                files: [
                    { 
                        id: '1', 
                        name: 'test.txt', 
                        mimeType: 'text/plain', 
                        size: 1024, 
                        modifiedTime: '2023-01-01T00:00:00Z',
                        webViewLink: 'https://drive.google.com/file/d/1'
                    }
                ]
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
            
            // Verify file is selected
            await waitFor(() => {
                expect(screen.getByText('Selected: test.txt (0 KB)')).toBeInTheDocument();
            });

            fireEvent.click(uploadButton);

            await waitFor(() => {
                expect(screen.getByText('File uploaded successfully! "test.txt"')).toBeInTheDocument();
            });

            // Verify files list is refreshed
            await waitFor(() => {
                expect(screen.getByText('test.txt')).toBeInTheDocument();
            });
        });

        test('validates input before API calls', async () => {
            render(<WPMUDEV_DriveTest />);

            // Test empty credentials validation
            const saveButton = screen.getByRole('button', { name: 'Save Credentials' });
            fireEvent.click(saveButton);

            await waitFor(() => {
                expect(screen.getByText('Please fill in both Client ID and Client Secret.')).toBeInTheDocument();
            });

            // Verify no API call was made
            expect(apiFetch).not.toHaveBeenCalled();

            // Test folder name validation
            global.window.wpmudevDriveTest.hasCredentials = true;
            global.window.wpmudevDriveTest.authStatus = true;
            
            render(<WPMUDEV_DriveTest />);

            // Wait for loading to finish
            await waitFor(() => {
                expect(screen.queryByText('Loading...')).not.toBeInTheDocument();
            });

            const createButton = screen.getByRole('button', { name: 'Create Folder' });
            fireEvent.click(createButton);

            await waitFor(() => {
                expect(screen.getByText('Please enter a folder name.')).toBeInTheDocument();
            });

            // Verify no API call was made
            expect(apiFetch).not.toHaveBeenCalled();
        });
    });

    describe('State Management Integration', () => {
        test('maintains consistent state across operations', async () => {
            global.window.wpmudevDriveTest.hasCredentials = true;
            global.window.wpmudevDriveTest.authStatus = true;
            
            render(<WPMUDEV_DriveTest />);

            // Load initial files
            apiFetch.mockResolvedValueOnce({ 
                success: true, 
                files: [
                    { id: '1', name: 'file1.txt', mimeType: 'text/plain' }
                ]
            });

            const refreshButton = screen.getByRole('button', { name: 'Refresh Files' });
            fireEvent.click(refreshButton);

            await waitFor(() => {
                expect(screen.getByText('file1.txt')).toBeInTheDocument();
            });

            // Create folder and verify files list updates
            apiFetch.mockResolvedValueOnce({ 
                success: true, 
                folder: { id: '2', name: 'New Folder' }
            });

            // Mock updated files list after folder creation
            apiFetch.mockResolvedValueOnce({ 
                success: true, 
                files: [
                    { id: '1', name: 'file1.txt', mimeType: 'text/plain' },
                    { id: '2', name: 'New Folder', mimeType: 'application/vnd.google-apps.folder' }
                ]
            });

            const folderInput = screen.getByLabelText('Folder Name');
            const createButton = screen.getByRole('button', { name: 'Create Folder' });

            fireEvent.change(folderInput, { target: { value: 'New Folder' } });
            fireEvent.click(createButton);

            await waitFor(() => {
                expect(screen.getByText('Folder created successfully! "New Folder"')).toBeInTheDocument();
            });

            // Verify both files are now shown
            await waitFor(() => {
                expect(screen.getByText('file1.txt')).toBeInTheDocument();
                expect(screen.getByText('New Folder')).toBeInTheDocument();
            });
        });
    });
});