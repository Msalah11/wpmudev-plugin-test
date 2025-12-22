module.exports = function (grunt) {
  require("load-grunt-tasks")(grunt);

  const copyFiles = [
    "app/**",
    "core/**",
    "languages/**",
    "assets/**",
    "uninstall.php",
    "wp-integrator-x.php",
    "vendor/**",
    "!vendor/bin/**",
    "!vendor/**/tests/**",
    "!vendor/**/test/**",
    "!vendor/**/docs/**",
    "!vendor/**/doc/**",
    "!vendor/**/examples/**",
    "!vendor/**/example/**",
    "!vendor/**/*.md",
    "!vendor/**/README*",
    "!vendor/**/CHANGELOG*",
    "!vendor/**/LICENSE*",
    "!vendor/**/SECURITY*",
    "!vendor/**/UPGRADING*",
    "!vendor/**/BACKERS*",
    "!vendor/**/.git*",
    "!vendor/**/phpunit.xml*",
    "!vendor/**/composer.json",
    "!vendor/**/package.json",
    "!vendor/**/*.txt",
    "!**/*.map",
    "!node_modules/**",
    "!src/**",
    "!tests/**",
    "!build/**",
    "!.git/**",
    "!.gitignore",
    "!Gruntfile.js",
    "!gulpfile.js",
    "!webpack.config.js",
    "!phpcs.ruleset.xml",
    "!phpunit.xml.dist",
    "!package.json",
    "!composer.json",
    "!composer.lock",
    "!package-lock.json",
    "!QUESTIONS.md",
    "!README.md",
  ];

  const excludeCopyFilesPro = copyFiles.slice(0).concat(["changelog.txt"]);
  // Temporary removed
  // const changelog = grunt.file.read('.changelog')

  grunt.initConfig({
    pkg: grunt.file.readJSON("package.json"),

    // Clean temp folders and release copies.
    clean: {
      temp: {
        src: ["**/*.tmp", "**/.afpDeleted*", "**/.DS_Store"],
        dot: true,
        filter: "isFile",
      },
      assets: ["assets/css/**", "assets/js/**"],
      folder_v2: ["build/**"],
    },

    checktextdomain: {
      options: {
        text_domain: "wp-integrator-x",
        keywords: [
          "__:1,2d",
          "_e:1,2d",
          "_x:1,2c,3d",
          "esc_html__:1,2d",
          "esc_html_e:1,2d",
          "esc_html_x:1,2c,3d",
          "esc_attr__:1,2d",
          "esc_attr_e:1,2d",
          "esc_attr_x:1,2c,3d",
          "_ex:1,2c,3d",
          "_n:1,2,4d",
          "_nx:1,2,4c,5d",
          "_n_noop:1,2,3d",
          "_nx_noop:1,2,3c,4d",
        ],
      },
      files: {
        src: [
          "app/templates/**/*.php",
          "core/**/*.php",
          "!core/external/**", // Exclude external libs.
        ],
        expand: true,
      },
    },

    copy: {
      pro: {
        src: excludeCopyFilesPro,
        dest: "build/<%= pkg.name %>/",
      },
    },

    compress: {
      pro: {
        options: {
          mode: "zip",
          archive: "./build/<%= pkg.name %>-<%= pkg.version %>.zip",
        },
        expand: true,
        cwd: "build/<%= pkg.name %>/",
        src: ["**/*"],
        dest: "<%= pkg.name %>/",
      },
    },
  });

  grunt.loadNpmTasks("grunt-search");

  grunt.registerTask("version-compare", ["search"]);
  grunt.registerTask("finish", function () {
    const json = grunt.file.readJSON("package.json");
    const file = "./build/" + json.name + "-" + json.version + ".zip";
    grunt.log.writeln("Process finished.");

    grunt.log.writeln("----------");
  });

  grunt.registerTask("build", [
    "checktextdomain",
    "copy:pro",
    "vendorCleanup",
    "compress:pro",
  ]);

  // Custom task to clean up vendor directory after copy
  grunt.registerTask(
    "vendorCleanup",
    "Clean up vendor directory in build folder",
    function () {
      const buildPath =
        "build/" + grunt.file.readJSON("package.json").name + "/vendor";

      if (grunt.file.exists(buildPath)) {
        // Remove development-only packages
        const devPackages = [
          "dealerdirect/phpcodesniffer-composer-installer",
          "wp-coding-standards/wpcs",
          "phpcompatibility/php-compatibility",
          "phpcompatibility/phpcompatibility-paragonie",
          "phpcompatibility/phpcompatibility-wp",
          "phpcsstandards/phpcsextra",
          "phpcsstandards/phpcsutils",
          "squizlabs/php_codesniffer",
        ];

        devPackages.forEach(function (pkg) {
          const pkgPath = buildPath + "/" + pkg;
          if (grunt.file.exists(pkgPath)) {
            grunt.file.delete(pkgPath, { force: true });
            grunt.log.writeln("Removed dev package: " + pkg);
          }
        });

        // Remove additional unnecessary files
        const filesToRemove = [
          buildPath + "/bin",
          buildPath + "/composer/installed.json",
        ];

        filesToRemove.forEach(function (filePath) {
          if (grunt.file.exists(filePath)) {
            grunt.file.delete(filePath, { force: true });
            grunt.log.writeln(
              "Removed: " + filePath.replace(buildPath + "/", "")
            );
          }
        });

        grunt.log.writeln("Vendor cleanup completed");
      }
    }
  );

  grunt.registerTask("preBuildClean", [
    "clean:temp",
    "clean:assets",
    "clean:folder_v2",
  ]);
};
