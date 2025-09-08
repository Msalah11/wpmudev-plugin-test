<?php
/**
 * Vendor Directory Cleanup Script
 * 
 * This script removes unnecessary files from vendor packages to reduce
 * the final plugin package size. It removes test files, documentation,
 * examples, and other development-only files.
 */

class VendorCleanup {
    
    private $vendorPath;
    private $removedFiles = [];
    private $removedDirs = [];
    private $totalSizeSaved = 0;
    
    public function __construct($vendorPath = null) {
        $this->vendorPath = $vendorPath ?: __DIR__ . '/../vendor';
    }
    
    /**
     * Run the cleanup process
     */
    public function run() {
        if (!is_dir($this->vendorPath)) {
            echo "Vendor directory not found: {$this->vendorPath}\n";
            return false;
        }
        
        echo "Starting vendor cleanup in: {$this->vendorPath}\n";
        
        $this->removeDevPackages();
        $this->removeUnnecessaryFiles();
        $this->removeTestDirectories();
        $this->removeDocumentationFiles();
        $this->optimizeComposerFiles();
        
        $this->printSummary();
        
        return true;
    }
    
    /**
     * Remove development-only packages
     */
    private function removeDevPackages() {
        $devPackages = [
            'dealerdirect/phpcodesniffer-composer-installer',
            'wp-coding-standards/wpcs',
            'phpcompatibility/php-compatibility',
            'phpcompatibility/phpcompatibility-paragonie',
            'phpcompatibility/phpcompatibility-wp',
            'phpcsstandards/phpcsextra',
            'phpcsstandards/phpcsutils',
            'squizlabs/php_codesniffer'
        ];
        
        foreach ($devPackages as $package) {
            $packagePath = $this->vendorPath . '/' . $package;
            if (is_dir($packagePath)) {
                $this->removeDirectory($packagePath);
                echo "Removed dev package: {$package}\n";
            }
        }
    }
    
    /**
     * Remove unnecessary files from all packages
     */
    private function removeUnnecessaryFiles() {
        $patterns = [
            '*.md',
            'README*',
            'CHANGELOG*',
            'LICENSE*',
            'SECURITY*',
            'UPGRADING*',
            'BACKERS*',
            'CONTRIBUTING*',
            'AUTHORS*',
            'HISTORY*',
            '*.txt',
            '.git*',
            'phpunit.xml*',
            'composer.json',
            'package.json',
            'package-lock.json',
            'yarn.lock',
            '.travis.yml',
            '.github',
            'Makefile',
            'build.xml'
        ];
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->vendorPath, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        
        foreach ($iterator as $file) {
            $filename = $file->getFilename();
            $filepath = $file->getPathname();
            
            foreach ($patterns as $pattern) {
                if (fnmatch($pattern, $filename)) {
                    if ($file->isFile()) {
                        $this->removeFile($filepath);
                    } elseif ($file->isDir()) {
                        $this->removeDirectory($filepath);
                    }
                    break;
                }
            }
        }
    }
    
    /**
     * Remove test directories
     */
    private function removeTestDirectories() {
        $testDirs = ['tests', 'test', 'Test', 'Tests'];
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->vendorPath, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        
        foreach ($iterator as $file) {
            if ($file->isDir() && in_array($file->getFilename(), $testDirs)) {
                $this->removeDirectory($file->getPathname());
            }
        }
    }
    
    /**
     * Remove documentation directories
     */
    private function removeDocumentationFiles() {
        $docDirs = ['docs', 'doc', 'documentation', 'examples', 'example', 'demo', 'demos'];
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->vendorPath, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        
        foreach ($iterator as $file) {
            if ($file->isDir() && in_array(strtolower($file->getFilename()), $docDirs)) {
                $this->removeDirectory($file->getPathname());
            }
        }
    }
    
    /**
     * Optimize composer files
     */
    private function optimizeComposerFiles() {
        // Remove bin directory
        $binPath = $this->vendorPath . '/bin';
        if (is_dir($binPath)) {
            $this->removeDirectory($binPath);
        }
        
        // Remove installed.json (not needed in production)
        $installedJson = $this->vendorPath . '/composer/installed.json';
        if (file_exists($installedJson)) {
            $this->removeFile($installedJson);
        }
    }
    
    /**
     * Remove a file and track the operation
     */
    private function removeFile($filepath) {
        if (file_exists($filepath)) {
            $size = filesize($filepath);
            if (unlink($filepath)) {
                $this->removedFiles[] = $filepath;
                $this->totalSizeSaved += $size;
            }
        }
    }
    
    /**
     * Remove a directory and track the operation
     */
    private function removeDirectory($dirpath) {
        if (is_dir($dirpath)) {
            $size = $this->getDirectorySize($dirpath);
            if ($this->deleteDirectory($dirpath)) {
                $this->removedDirs[] = $dirpath;
                $this->totalSizeSaved += $size;
            }
        }
    }
    
    /**
     * Recursively delete a directory
     */
    private function deleteDirectory($dir) {
        if (!is_dir($dir)) {
            return false;
        }
        
        $files = array_diff(scandir($dir), ['.', '..']);
        
        foreach ($files as $file) {
            $path = $dir . DIRECTORY_SEPARATOR . $file;
            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                unlink($path);
            }
        }
        
        return rmdir($dir);
    }
    
    /**
     * Get the total size of a directory
     */
    private function getDirectorySize($dir) {
        $size = 0;
        
        if (!is_dir($dir)) {
            return 0;
        }
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $size += $file->getSize();
            }
        }
        
        return $size;
    }
    
    /**
     * Print cleanup summary
     */
    private function printSummary() {
        echo "\n=== Vendor Cleanup Summary ===\n";
        echo "Files removed: " . count($this->removedFiles) . "\n";
        echo "Directories removed: " . count($this->removedDirs) . "\n";
        echo "Total size saved: " . $this->formatBytes($this->totalSizeSaved) . "\n";
        echo "Cleanup completed successfully!\n";
    }
    
    /**
     * Format bytes to human readable format
     */
    private function formatBytes($bytes, $precision = 2) {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        
        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }
        
        return round($bytes, $precision) . ' ' . $units[$i];
    }
}

// Run the cleanup if this script is executed directly
if (basename(__FILE__) === basename($_SERVER['SCRIPT_NAME'])) {
    $vendorPath = isset($argv[1]) ? $argv[1] : null;
    $cleanup = new VendorCleanup($vendorPath);
    $cleanup->run();
}