import React from 'react';
import { createRoot, render, StrictMode } from '@wordpress/element';
import GoogleDriveApp from './GoogleDriveApp';

import "./scss/style.scss"

const domElement = document.getElementById( window.WPIntegratorXDriveTest.dom_element_id );

if ( createRoot ) {
    createRoot( domElement ).render(<StrictMode><GoogleDriveApp/></StrictMode>);
} else {
    render( <StrictMode><GoogleDriveApp/></StrictMode>, domElement );
}