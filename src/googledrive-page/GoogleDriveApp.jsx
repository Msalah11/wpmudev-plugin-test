import React, { useState, useEffect } from 'react';
import { __ } from '@wordpress/i18n';
import { createInterpolateElement } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

const GoogleDriveApp = () => {
    const [isAuthenticated, setIsAuthenticated] = useState(window.wpmudevDriveTest.authStatus || false);
    const [hasCredentials, setHasCredentials] = useState(window.wpmudevDriveTest.hasCredentials || false);
    const [showCredentials, setShowCredentials] = useState(!window.wpmudevDriveTest.hasCredentials);
    const [isLoading, setIsLoading] = useState(false);
    const [files, setFiles] = useState([]);
    const [uploadFile, setUploadFile] = useState(null);
    const [folderName, setFolderName] = useState('');
    const [notice, setNotice] = useState({ message: '', type: '' });
    const [credentials, setCredentials] = useState({
        clientId: '',
        clientSecret: ''
    });

    useEffect(() => {
        // Check authentication status on mount
        checkAuthStatus();

        // Check for auth success parameter
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('auth') === 'success') {
            showNotice(__('Successfully authenticated with Google Drive!', 'wpmudev-plugin-test'), 'success');
            // Remove the auth parameter from URL
            const newUrl = window.location.pathname + window.location.search.replace(/[?&]auth=success/, '');
            window.history.replaceState({}, document.title, newUrl);
        }
    }, []);

    useEffect(() => {
        console.log(isAuthenticated);
        // Load files when authenticated
        if (isAuthenticated && files.length === 0) {
            loadFiles();
        }
    }, [isAuthenticated]);

    const showNotice = (message, type = 'success') => {
        setNotice({ message, type });
        setTimeout(() => setNotice({ message: '', type: '' }), 5000);
    };

    const checkAuthStatus = async () => {
        try {
            const response = await apiFetch({
                path: '/wpmudev/v1/drive/auth-status',
                method: 'GET',
            });

            if (response.success) {
                console.log('Auth Status Response:', response);
                setHasCredentials(response.hasCredentials);
                setIsAuthenticated(response.isAuthenticated);
                setShowCredentials(!response.hasCredentials);

                // Show debug info if available
                if (response.debug) {
                    console.log('Debug Info:', response.debug);
                }
            }
        } catch (error) {
            console.error('Error checking auth status:', error);
            // Don't show error to user, just use default state
        }
    };

    const handleSaveCredentials = async () => {
        if (!credentials.clientId.trim() || !credentials.clientSecret.trim()) {
            showNotice(__('Please fill in both Client ID and Client Secret.', 'wpmudev-plugin-test'), 'error');
            return;
        }

        setIsLoading(true);

        try {
            const response = await apiFetch({
                path: '/wpmudev/v1/drive/save-credentials',
                method: 'POST',
                data: {
                    client_id: credentials.clientId.trim(),
                    client_secret: credentials.clientSecret.trim(),
                },
            });

            if (response.success) {
                showNotice(__('Credentials saved successfully!', 'wpmudev-plugin-test'), 'success');
                setHasCredentials(true);
                setShowCredentials(false);
                // Refresh auth status to get latest state
                await checkAuthStatus();
            } else {
                showNotice(response.message || __('Failed to save credentials.', 'wpmudev-plugin-test'), 'error');
            }
        } catch (error) {
            console.error('Error saving credentials:', error);
            showNotice(
                error.message || __('An error occurred while saving credentials.', 'wpmudev-plugin-test'),
                'error'
            );
        } finally {
            setIsLoading(false);
        }
    };

    const handleAuth = async () => {
        if (!hasCredentials) {
            showNotice(__('Please save your credentials first.', 'wpmudev-plugin-test'), 'error');
            return;
        }

        setIsLoading(true);

        try {
            const response = await apiFetch({
                path: '/wpmudev/v1/drive/auth',
                method: 'POST',
            });

            if (response.success && response.auth_url) {
                // Redirect to Google OAuth URL
                window.location.href = response.auth_url;
            } else {
                showNotice(response.message || __('Failed to start authentication.', 'wpmudev-plugin-test'), 'error');
                setIsLoading(false);
            }
        } catch (error) {
            console.error('Error starting authentication:', error);
            showNotice(
                error.message || __('An error occurred while starting authentication.', 'wpmudev-plugin-test'),
                'error'
            );
            setIsLoading(false);
        }
    };

    const loadFiles = async () => {
        if (!isAuthenticated) {
            showNotice(__('Please authenticate with Google Drive first.', 'wpmudev-plugin-test'), 'error');
            return;
        }

        setIsLoading(true);

        try {
            const response = await apiFetch({
                path: '/wpmudev/v1/drive/files',
                method: 'GET',
            });

            if (response.success) {
                setFiles(response.files || []);
                showNotice(
                    __('Files loaded successfully!', 'wpmudev-plugin-test') +
                    ` (${response.files?.length || 0} ${__('files found', 'wpmudev-plugin-test')})`,
                    'success'
                );
            } else {
                showNotice(response.message || __('Failed to load files.', 'wpmudev-plugin-test'), 'error');
            }
        } catch (error) {
            console.error('Error loading files:', error);

            // Handle authentication errors
            if (error.code === 'unauthorized' || error.code === 'no_access_token') {
                setIsAuthenticated(false);
                showNotice(__('Authentication expired. Please re-authenticate with Google Drive.', 'wpmudev-plugin-test'), 'error');
            } else {
                showNotice(
                    error.message || __('An error occurred while loading files.', 'wpmudev-plugin-test'),
                    'error'
                );
            }
        } finally {
            setIsLoading(false);
        }
    };

    const handleUpload = async () => {
        if (!uploadFile) {
            showNotice(__('Please select a file to upload.', 'wpmudev-plugin-test'), 'error');
            return;
        }

        if (!isAuthenticated) {
            showNotice(__('Please authenticate with Google Drive first.', 'wpmudev-plugin-test'), 'error');
            return;
        }

        setIsLoading(true);

        try {
            const formData = new FormData();
            formData.append('file', uploadFile);

            const response = await apiFetch({
                path: '/wpmudev/v1/drive/upload',
                method: 'POST',
                body: formData,
            });

            if (response.success) {
                showNotice(
                    __('File uploaded successfully!', 'wpmudev-plugin-test') +
                    ` "${response.file?.name || uploadFile.name}"`,
                    'success'
                );
                setUploadFile(null);
                // Clear the file input
                const fileInput = document.querySelector('#drive-file-input');
                if (fileInput) {
                    fileInput.value = '';
                }
                // Refresh files list
                await loadFiles();
            } else {
                showNotice(response.message || __('Failed to upload file.', 'wpmudev-plugin-test'), 'error');
            }
        } catch (error) {
            console.error('Error uploading file:', error);

            // Handle authentication errors
            if (error.code === 'unauthorized' || error.code === 'no_access_token') {
                setIsAuthenticated(false);
                showNotice(__('Authentication expired. Please re-authenticate with Google Drive.', 'wpmudev-plugin-test'), 'error');
            } else {
                showNotice(
                    error.message || __('An error occurred while uploading the file.', 'wpmudev-plugin-test'),
                    'error'
                );
            }
        } finally {
            setIsLoading(false);
        }
    };

    const handleDownload = async (fileId, fileName) => {
        if (!fileId) {
            showNotice(__('Invalid file ID.', 'wpmudev-plugin-test'), 'error');
            return;
        }

        if (!isAuthenticated) {
            showNotice(__('Please authenticate with Google Drive first.', 'wpmudev-plugin-test'), 'error');
            return;
        }

        setIsLoading(true);

        try {
            const response = await apiFetch({
                path: `/wpmudev/v1/drive/download?file_id=${encodeURIComponent(fileId)}`,
                method: 'GET',
            });

            if (response.success && response.content) {
                // Create blob from base64 content
                const byteCharacters = atob(response.content);
                const byteNumbers = new Array(byteCharacters.length);
                for (let i = 0; i < byteCharacters.length; i++) {
                    byteNumbers[i] = byteCharacters.charCodeAt(i);
                }
                const byteArray = new Uint8Array(byteNumbers);
                const blob = new Blob([byteArray], { type: response.mimeType || 'application/octet-stream' });

                // Create download link
                const url = window.URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = response.filename || fileName || 'download';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                window.URL.revokeObjectURL(url);

                showNotice(
                    __('File downloaded successfully!', 'wpmudev-plugin-test') +
                    ` "${response.filename || fileName}"`,
                    'success'
                );
            } else {
                showNotice(response.message || __('Failed to download file.', 'wpmudev-plugin-test'), 'error');
            }
        } catch (error) {
            console.error('Error downloading file:', error);

            // Handle authentication errors
            if (error.code === 'unauthorized' || error.code === 'no_access_token') {
                setIsAuthenticated(false);
                showNotice(__('Authentication expired. Please re-authenticate with Google Drive.', 'wpmudev-plugin-test'), 'error');
            } else if (error.code === 'file_too_large') {
                showNotice(__('File is too large to download via API. Please use the "View in Drive" link instead.', 'wpmudev-plugin-test'), 'error');
            } else {
                showNotice(
                    error.message || __('An error occurred while downloading the file.', 'wpmudev-plugin-test'),
                    'error'
                );
            }
        } finally {
            setIsLoading(false);
        }
    };

    const handleCreateFolder = async () => {
        if (!folderName.trim()) {
            showNotice(__('Please enter a folder name.', 'wpmudev-plugin-test'), 'error');
            return;
        }

        if (!isAuthenticated) {
            showNotice(__('Please authenticate with Google Drive first.', 'wpmudev-plugin-test'), 'error');
            return;
        }

        setIsLoading(true);

        try {
            const response = await apiFetch({
                path: '/wpmudev/v1/drive/create-folder',
                method: 'POST',
                data: {
                    name: folderName.trim(),
                },
            });

            if (response.success) {
                showNotice(
                    __('Folder created successfully!', 'wpmudev-plugin-test') +
                    ` "${response.folder?.name || folderName}"`,
                    'success'
                );
                setFolderName('');
                // Refresh files list
                await loadFiles();
            } else {
                showNotice(response.message || __('Failed to create folder.', 'wpmudev-plugin-test'), 'error');
            }
        } catch (error) {
            console.error('Error creating folder:', error);

            // Handle authentication errors
            if (error.code === 'unauthorized' || error.code === 'no_access_token') {
                setIsAuthenticated(false);
                showNotice(__('Authentication expired. Please re-authenticate with Google Drive.', 'wpmudev-plugin-test'), 'error');
            } else {
                showNotice(
                    error.message || __('An error occurred while creating the folder.', 'wpmudev-plugin-test'),
                    'error'
                );
            }
        } finally {
            setIsLoading(false);
        }
    };

    const handleDisconnect = async () => {
        if (!window.confirm(__('Are you sure you want to disconnect from Google Drive?', 'wpmudev-plugin-test'))) {
            return;
        }

        setIsLoading(true);

        try {
            const response = await apiFetch({
                path: '/wpmudev/v1/drive/disconnect',
                method: 'POST',
            });

            if (response.success) {
                showNotice(__('Successfully disconnected from Google Drive.', 'wpmudev-plugin-test'), 'success');
                setIsAuthenticated(false);
                setFiles([]);
                // Refresh auth status
                await checkAuthStatus();
            } else {
                showNotice(response.message || __('Failed to disconnect from Google Drive.', 'wpmudev-plugin-test'), 'error');
            }
        } catch (error) {
            console.error('Error disconnecting:', error);
            showNotice(
                error.message || __('An error occurred while disconnecting.', 'wpmudev-plugin-test'),
                'error'
            );
        } finally {
            setIsLoading(false);
        }
    };

    return (
        <>
            <div className="sui-header">
                <h1 className="sui-header-title">
                    {__('Google Drive Test', 'wpmudev-plugin-test')}
                </h1>
                <p className="sui-description">{__('Test Google Drive API integration for applicant assessment', 'wpmudev-plugin-test')}</p>
                <div className="sui-actions-right">
                    <button
                        className="sui-button sui-button-ghost"
                        onClick={checkAuthStatus}
                        disabled={isLoading}
                    >
                        <span className="sui-icon-refresh" aria-hidden="true"></span>
                        {__('Refresh Status', 'wpmudev-plugin-test')}
                    </button>
                </div>
            </div>

            {/* Debug Info */}
            <div className="sui-box" style={{ marginBottom: '20px', backgroundColor: '#f8f9fa' }}>
                <div className="sui-box-header">
                    <h3 className="sui-box-title">{__('Debug Info', 'wpmudev-plugin-test')}</h3>
                </div>
                <div className="sui-box-body">
                    <p><strong>Has Credentials:</strong> {hasCredentials ? 'Yes' : 'No'}</p>
                    <p><strong>Is Authenticated:</strong> {isAuthenticated ? 'Yes' : 'No'}</p>
                    <p><strong>Show Credentials:</strong> {showCredentials ? 'Yes' : 'No'}</p>
                    <p><strong>Current View:</strong> {
                        showCredentials ? 'Credentials Form' :
                            !isAuthenticated ? 'Authentication Required' :
                                'File Operations'
                    }</p>
                </div>
            </div>

            {notice.message && (
                <div className={`sui-notice sui-notice-${notice.type === 'error' ? 'error' : 'success'}`}>
                    <div className="sui-notice-content">
                        <div className="sui-notice-message">
                            <span className="sui-notice-icon sui-icon-info sui-md" aria-hidden="true"></span>
                            <p>{notice.message}</p>
                        </div>
                    </div>
                    <div className="sui-notice-actions">
                        <button
                            className="sui-button-icon sui-button-float--right"
                            onClick={() => setNotice({ message: '', type: '' })}
                        >
                            <span className="sui-icon-check" aria-hidden="true"></span>
                            <span className="sui-screen-reader-text">{__('Close this notice', 'wpmudev-plugin-test')}</span>
                        </button>
                    </div>
                </div>
            )}

            {showCredentials ? (
                <div className="sui-box">
                    <div className="sui-box-header">
                        <h2 className="sui-box-title">{__('Set Google Drive Credentials', 'wpmudev-plugin-test')}</h2>
                    </div>
                    <div className="sui-box-body">
                        <div className="sui-box-settings-row">
                            <div className="sui-box-settings-col-1">
                                <span className="sui-settings-label">{__('Client ID', 'wpmudev-plugin-test')}</span>
                                <span className="sui-description">
                                    {createInterpolateElement(
                                        __('You can get Client ID from <a>Google Cloud Console</a>. Make sure to enable Google Drive API.', 'wpmudev-plugin-test'),
                                        {
                                            a: <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener noreferrer" />,
                                        }
                                    )}
                                </span>
                            </div>
                            <div className="sui-box-settings-col-2">
                                <div className="sui-form-field">
                                    <input
                                        type="text"
                                        className="sui-form-control"
                                        value={credentials.clientId}
                                        onChange={(e) => setCredentials({ ...credentials, clientId: e.target.value })}
                                        placeholder={__('Enter your Google Client ID', 'wpmudev-plugin-test')}
                                    />
                                </div>
                            </div>
                        </div>

                        <div className="sui-box-settings-row">
                            <div className="sui-box-settings-col-1">
                                <span className="sui-settings-label">{__('Client Secret', 'wpmudev-plugin-test')}</span>
                                <span className="sui-description">
                                    {createInterpolateElement(
                                        __('You can get Client Secret from <a>Google Cloud Console</a>.', 'wpmudev-plugin-test'),
                                        {
                                            a: <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener noreferrer" />,
                                        }
                                    )}
                                </span>
                            </div>
                            <div className="sui-box-settings-col-2">
                                <div className="sui-form-field">
                                    <input
                                        type="password"
                                        className="sui-form-control"
                                        value={credentials.clientSecret}
                                        onChange={(e) => setCredentials({ ...credentials, clientSecret: e.target.value })}
                                        placeholder={__('Enter your Google Client Secret', 'wpmudev-plugin-test')}
                                    />
                                </div>
                            </div>
                        </div>

                        <div className="sui-box-settings-row">
                            <span>
                                {__('Please use this URL', 'wpmudev-plugin-test')} <em>{window.wpmudevDriveTest.redirectUri}</em> {__('in your Google API\'s', 'wpmudev-plugin-test')} <strong>{__('Authorized redirect URIs', 'wpmudev-plugin-test')}</strong> {__('field.', 'wpmudev-plugin-test')}
                            </span>
                        </div>

                        <div className="sui-box-settings-row">
                            <p><strong>{__('Required scopes for Google Drive API:', 'wpmudev-plugin-test')}</strong></p>
                            <ul>
                                <li>https://www.googleapis.com/auth/drive.file</li>
                                <li>https://www.googleapis.com/auth/drive.readonly</li>
                            </ul>
                        </div>
                    </div>
                    <div className="sui-box-footer">
                        <div className="sui-actions-right">
                            <button
                                className={`sui-button ${isLoading ? 'sui-button-onload' : ''}`}
                                onClick={handleSaveCredentials}
                                disabled={isLoading}
                            >
                                {isLoading && <span className="sui-icon-loader sui-loading" aria-hidden="true"></span>}
                                {__('Save Credentials', 'wpmudev-plugin-test')}
                            </button>
                        </div>
                    </div>
                </div>
            ) : !isAuthenticated ? (
                <div className="sui-box">
                    <div className="sui-box-header">
                        <h2 className="sui-box-title">{__('Authenticate with Google Drive', 'wpmudev-plugin-test')}</h2>
                    </div>
                    <div className="sui-box-body">
                        <div className="sui-box-settings-row">
                            <p>{__('Please authenticate with Google Drive to proceed with the test.', 'wpmudev-plugin-test')}</p>
                            <p><strong>{__('This test will require the following permissions:', 'wpmudev-plugin-test')}</strong></p>
                            <ul>
                                <li>{__('View and manage Google Drive files', 'wpmudev-plugin-test')}</li>
                                <li>{__('Upload new files to Drive', 'wpmudev-plugin-test')}</li>
                                <li>{__('Create folders in Drive', 'wpmudev-plugin-test')}</li>
                            </ul>
                        </div>
                    </div>
                    <div className="sui-box-footer">
                        <div className="sui-actions-left">
                            <button
                                className="sui-button sui-button-ghost"
                                onClick={() => setShowCredentials(true)}
                            >
                                {__('Change Credentials', 'wpmudev-plugin-test')}
                            </button>
                        </div>
                        <div className="sui-actions-right">
                            <button
                                className={`sui-button ${isLoading ? 'sui-button-onload' : ''}`}
                                onClick={handleAuth}
                                disabled={isLoading}
                            >
                                {isLoading && <span className="sui-icon-loader sui-loading" aria-hidden="true"></span>}
                                {__('Authenticate with Google Drive', 'wpmudev-plugin-test')}
                            </button>
                        </div>
                    </div>
                </div>
            ) : (
                <>
                    {/* File Upload Section */}
                    <div className="sui-box">
                        <div className="sui-box-header">
                            <h2 className="sui-box-title">{__('Upload File to Drive', 'wpmudev-plugin-test')}</h2>
                        </div>
                        <div className="sui-box-body">
                            <div className="sui-box-settings-row">
                                <div className="sui-box-settings-col-1">
                                    <span className="sui-settings-label">{__('Select File', 'wpmudev-plugin-test')}</span>
                                    <span className="sui-description">{__('Choose a file to upload to your Google Drive.', 'wpmudev-plugin-test')}</span>
                                </div>
                                <div className="sui-box-settings-col-2">
                                    <div className="sui-upload">
                                        <input
                                            type="file"
                                            onChange={(e) => setUploadFile(e.target.files[0])}
                                            className="sui-upload-input"
                                            id="drive-file-input"
                                        />
                                        <label htmlFor="drive-file-input" className="sui-upload-label">
                                            <span className="sui-icon-upload-cloud" aria-hidden="true"></span>
                                            {__('Choose File', 'wpmudev-plugin-test')}
                                        </label>
                                        {uploadFile && (
                                            <div className="sui-upload-file">
                                                <span className="sui-file-name">{uploadFile.name}</span>
                                                <span className="sui-file-size">({Math.round(uploadFile.size / 1024)} KB)</span>
                                            </div>
                                        )}
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div className="sui-box-footer">
                            <div className="sui-actions-right">
                                <button
                                    className={`sui-button ${isLoading ? 'sui-button-onload' : ''}`}
                                    onClick={handleUpload}
                                    disabled={isLoading || !uploadFile}
                                >
                                    {isLoading && <span className="sui-icon-loader sui-loading" aria-hidden="true"></span>}
                                    <span className="sui-icon-upload-cloud" aria-hidden="true"></span>
                                    {__('Upload to Drive', 'wpmudev-plugin-test')}
                                </button>
                            </div>
                        </div>
                    </div>

                    {/* Create Folder Section */}
                    <div className="sui-box">
                        <div className="sui-box-header">
                            <h2 className="sui-box-title">{__('Create New Folder', 'wpmudev-plugin-test')}</h2>
                        </div>
                        <div className="sui-box-body">
                            <div className="sui-box-settings-row">
                                <div className="sui-box-settings-col-1">
                                    <span className="sui-settings-label">{__('Folder Name', 'wpmudev-plugin-test')}</span>
                                    <span className="sui-description">{__('Enter a name for the new folder to create in Google Drive.', 'wpmudev-plugin-test')}</span>
                                </div>
                                <div className="sui-box-settings-col-2">
                                    <div className="sui-form-field">
                                        <input
                                            type="text"
                                            className="sui-form-control"
                                            value={folderName}
                                            onChange={(e) => setFolderName(e.target.value)}
                                            placeholder={__('Enter folder name', 'wpmudev-plugin-test')}
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div className="sui-box-footer">
                            <div className="sui-actions-right">
                                <button
                                    className={`sui-button sui-button-ghost ${isLoading ? 'sui-button-onload' : ''}`}
                                    onClick={handleCreateFolder}
                                    disabled={isLoading || !folderName.trim()}
                                >
                                    {isLoading && <span className="sui-icon-loader sui-loading" aria-hidden="true"></span>}
                                    <span className="sui-icon-folder" aria-hidden="true"></span>
                                    {__('Create Folder', 'wpmudev-plugin-test')}
                                </button>
                            </div>
                        </div>
                    </div>

                    {/* Files List Section */}
                    <div className="sui-box">
                        <div className="sui-box-header">
                            <h2 className="sui-box-title">{__('Your Drive Files', 'wpmudev-plugin-test')}</h2>
                            <div className="sui-actions-right">
                                <button
                                    className="sui-button sui-button-red"
                                    onClick={handleDisconnect}
                                    disabled={isLoading}
                                >
                                    <span className="sui-icon-power-on-off" aria-hidden="true"></span>
                                    {__('Disconnect', 'wpmudev-plugin-test')}
                                </button>
                                <button
                                    className={`sui-button sui-button-ghost ${isLoading ? 'sui-button-onload' : ''}`}
                                    onClick={loadFiles}
                                    disabled={isLoading}
                                >
                                    {isLoading && <span className="sui-icon-loader sui-loading" aria-hidden="true"></span>}
                                    <span className="sui-icon-refresh" aria-hidden="true"></span>
                                    {__('Refresh Files', 'wpmudev-plugin-test')}
                                </button>
                            </div>
                        </div>
                        <div className="sui-box-body">
                            {isLoading ? (
                                <div className="sui-box-settings-row">
                                    <div className="sui-loading-text">
                                        <span className="sui-icon-loader sui-loading" aria-hidden="true"></span>
                                        <p>{__('Loading files...', 'wpmudev-plugin-test')}</p>
                                    </div>
                                </div>
                            ) : files.length > 0 ? (
                                <div className="sui-box-settings-row">
                                    <table className="sui-table">
                                        <thead>
                                            <tr>
                                                <th>{__('File Name', 'wpmudev-plugin-test')}</th>
                                                <th>{__('Modified', 'wpmudev-plugin-test')}</th>
                                                <th>{__('Actions', 'wpmudev-plugin-test')}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {files.map((file) => (
                                                <tr key={file.id}>
                                                    <td className="sui-table-item-title">
                                                        <span className={`sui-icon-${file.isFolder ? 'folder' : 'document'}`} aria-hidden="true"></span>
                                                        {file.name}
                                                    </td>
                                                    <td>
                                                        {file.modifiedTime ? new Date(file.modifiedTime).toLocaleDateString() : __('Unknown date', 'wpmudev-plugin-test')}
                                                    </td>
                                                    <td>
                                                        <div className="sui-dropdown">
                                                            <button className="sui-button-icon sui-dropdown-anchor">
                                                                <span className="sui-icon-widget-settings-config" aria-hidden="true"></span>
                                                            </button>
                                                            <ul>
                                                                {file.webViewLink && (
                                                                    <li>
                                                                        <a href={file.webViewLink} target="_blank" rel="noopener noreferrer">
                                                                            <span className="sui-icon-eye" aria-hidden="true"></span>
                                                                            {__('View in Drive', 'wpmudev-plugin-test')}
                                                                        </a>
                                                                    </li>
                                                                )}
                                                                <li>
                                                                    <button onClick={() => handleDownload(file.id, file.name)} disabled={isLoading}>
                                                                        <span className="sui-icon-download" aria-hidden="true"></span>
                                                                        {__('Download', 'wpmudev-plugin-test')}
                                                                    </button>
                                                                </li>
                                                            </ul>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            ) : (
                                <div className="sui-box-settings-row">
                                    <div className="sui-message">
                                        <span className="sui-icon-info" aria-hidden="true"></span>
                                        <p>{__('No files found in your Drive. Upload a file or create a folder to get started.', 'wpmudev-plugin-test')}</p>
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                </>
            )}
        </>
    );
};

export default GoogleDriveApp;