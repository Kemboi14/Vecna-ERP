{
  description = "Vecna ERP dev shell: PHP 8.4 + Composer + Node 22";

  inputs.nixpkgs.url = "https://channels.nixos.org/nixos-unstable/nixexprs.tar.xz";

  outputs =
    { nixpkgs, ... }:
    let
      systems = [
        "x86_64-linux"
        "aarch64-linux"
      ];
      forAllSystems = f: nixpkgs.lib.genAttrs systems (system: f nixpkgs.legacyPackages.${system});
    in
    {
      devShells = forAllSystems (
        pkgs:
        let
          php = pkgs.php84.buildEnv {
            extensions =
              { enabled, all }:
              enabled
              ++ (with all; [
                bcmath
                gd
                gmp
                intl
                pcntl
                pdo_pgsql
                pgsql
                redis
                soap
                sockets
                zip
                xdebug
              ]);
            extraConfig = ''
              memory_limit = 1G
              upload_max_filesize = 64M
              post_max_size = 64M
              xdebug.mode = debug,develop
              xdebug.start_with_request = trigger
            '';
          };
        in
        {
          default = pkgs.mkShellNoCC {
            packages = [
              php
              php.packages.composer
              pkgs.phpactor
              pkgs.nodejs_22
              pkgs.sqlite
              pkgs.postgresql_16 # psql client
            ];
            shellHook = ''
              export PATH="$PWD/vendor/bin:$PWD/node_modules/.bin:$PATH"
            '';
          };
        }
      );

      formatter = forAllSystems (pkgs: pkgs.nixfmt-tree);
    };
}
