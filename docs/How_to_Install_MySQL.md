# **How to Install MySQL**

**Almost all web applications require server-based data storage, and** **[MySQL continues to be the most-used database solution](https://insights.stackoverflow.com/survey/2019#technology-_-databases)**. **This article discusses various options for using MySQL on your local system during development.**

[MySQL](https://www.mysql.com/) is a free, open-source relational database. [MariaDB](https://mariadb.com/) is a fork of the database created in 2010 following concerns about the Oracle acquisition of MySQL. (It's is functionally identical, so most of the concepts described in this article also apply to MariaDB.)

While NoSQL databases have surged in recent years, relational data is generally more practical for the majority of applications. That said, MySQL also supports NoSQL-like data structures such as [JSON fields](https://www.sitepoint.com/use-json-data-fields-mysql-databases/) so you can enjoy the benefits of both worlds.

The following sections examine three primary ways to use MySQL in your local development environment:

1. cloud-based solutions
2. using Docker containers
3. installing on your PC.

_This popular article was updated in 2020 to accurately reflect the current process for installing MySQL. For more on MySQL, read __[Jump Start MySQL](https://www.sitepoint.com/premium/books/jump-start-mysql?utm_source=blog&utm_medium=articles)__._

**Cloud-based MySQL**

MySQL services are offered by AWS, Azure, Google Cloud, Oracle, and many other specialist hosting services. Even low-cost shared hosts offer MySQL with remote HTTPS or tunneled SSH connections. You can therefore use a MySQL database remotely in local development. The benefits:

- no database software to install or manage
- your production environment can use the same system
- more than one developer can easily access the same data
- it's ideal for those using cloud-based IDEs or lower-specification devices such as Chromebooks
- features such as automatic scaling, replication, sharding, and backups may be included.

The downsides:

- set-up can still take considerable time
- connection libraries and processes may be subtly different across hosts
- experimentation is more risky; any developer can accidentally wipe or alter the database
- development will cease when you have no internet connection
- there may be eye-watering usage costs.

A cloud-based option may be practical for those with minimal database requirements or large teams working on the same complex datasets.

**Run MySQL Using Docker**

Docker is a platform which allows you to build, share, and run applications in _containers_. Think of a container as an isolated virtual machine with its own operating system, libraries, and the application files. _(In reality, containers are lightweight processes which share resources on the host.)_

A Docker image is a snapshot of a file system which can be run as a container. The [Docker Hub](https://hub.docker.com/) provides a wide range of images for popular applications, and databases including [MySQL](https://hub.docker.com/_/mysql) and [MariaDB](https://hub.docker.com/_/mariadb). The benefits:

- all developers can use the same Docker image on macOS, Linux, and Windows
- MySQL installation configuration and maintenance is minimal
- the same base image can be used in development and production environments
- developers retain the benefits of local development and can experiment without risk.

Docker is beyond the scope of this article, but key points to note:

- Docker is a client–server application. The server is responsible for managing images and containers and can be controlled via a REST API using the command line interface. You can therefore run the server daemon anywhere and connect to it from another machine.
- Separate containers should be used for each technology your web application requires. For example, your application could use three containers: a PHP-enabled Apache web server, a MySQL database, and an Elasticsearch engine.
- By default, containers don't retain state. Data saved within a file or database will be lost the next time the container restarts. Persistency is implemented by mounting a volume on the host.
- Each container can communicate with others in their own isolated network. Specific ports can be exposed to the host machine as necessary.
- A commercial, enterprise edition of Docker is available. This article refers to the open-source community edition, but the same techniques apply.

Install Docker

Instructions for installing the latest version of Docker on  **Linux**  are available on [Docker Docs](https://docs.docker.com/install/linux/docker-ce/ubuntu/). You can also use official repositories, although these are likely to have older editions. For example, on Ubuntu:
```bash
sudo apt-get update

sudo apt-get remove docker docker-engine docker.io

sudo apt install docker.io

sudo systemctl start docker

sudo systemctl enable docker
```

Installation will vary on other editions of Linux, so search the Web for appropriate instructions.

[Docker CE Desktop for macOS Sierra 10.12 and above](https://hub.docker.com/editions/community/docker-ce-desktop-mac) and [Docker CE Desktop for Windows 10 Professional](https://hub.docker.com/editions/community/docker-ce-desktop-windows) are available as installable packages. You must register at [Docker Hub](https://hub.docker.com/) and sign in to download.

Docker on Windows 10 uses the Hyper-V virtualization platform, which you can enable from the  **Turn Windows features on or off**  panel accessed from  **Programs and Features**  in the the Control Panel. Docker can also use the Windows Subsystem for Linux 2 (WSL2 — currently in beta).

To ensure Docker can access the Windows file system, choose  **Settings**  from the Docker tray icon menu, navigate to the  **Shared Drives**  pane, and check which drives the server is permitted to use.

![](docker_settings.png)

Check Docker has successfully installed by entering docker version at your command prompt. Optionally, try docker run hello-world to verify Docker can pull images and start containers as expected.

Run a MySQL Container

To make it easier for Docker containers to communicate, create a bridged network named dbnet or whatever name you prefer _(this step can be skipped if you just want to access MySQL from the host device)_:
```bash
docker network create --driver bridge dbnet
```

Now create a data folder on your system where MySQL tables will be stored — such as mkdir data.

The most recent MySQL 8 server can now be launched with:
```bash
docker run -d --rm --name mysql --net dbnet -p 3306:3306 -e MYSQL_ROOT_PASSWORD=mysecret -v $PWD/data:/var/lib/mysql mysql:8
```
Arguments used:

- -d runs the container as a background service.
- --rm removes the container when it stops running.
- --name mysql assigns a name of mysql to the container for easier management.
- -p 3306:3306 forwards the container port to the host. If you wanted to use port 3307 on the host, you would specify -p 3307:3306.
- -e defines an environment variable, in this case the default MySQL root user password is set to mysecret.
- -v mounts a volume so the /var/lib/mysql MySQL data folder in the container will be stored at the current folder's data subfolder on the host.

$PWD is the current folder, but this only works on macOS and Linux. Windows users must specify the whole path using forward slash notation — such as /c/mysql/data.

The first time you run this command, MySQL will take several minutes to start as the Docker image is downloaded and the MySQL container is configured. Subsequent restarts will be instantaneous, presuming you don't delete or change the original image. You can check progress at any time using:
```bash
docker logs mysql
```

Using the Container MySQL Command-line Tool

Once started, open a bash shell on the MySQL container using:
```bash
docker exec -it mysql bash
```
Then connect to the MySQL server as the root user:
```bash
mysql -u root -pmysecret
```
-p is followed by the password set in Docker's -e argument shown above. Don't add a space!

Any MySQL commands can now be used — such as show databases;, create database new; and so on.

Use a MySQL client

Any MySQL client application can connect to the server on port 3306 of the host machine.

If you don't have a MySQL client installed, [Adminer](https://www.adminer.org/) is a lightweight PHP database management tool which can also be run as a Docker container!
```bash
docker run -d --rm --name adminer --net dbnet -p 8080:8080 adminer
```
Once started, open http://localhost:8080 in your browser and enter mysql as the server name, root as the username, and mysecret as the password:

![](MySQL_Adminer.png)

Databases, users, tables, and associated settings can now be added, edited, or removed.

Stop Docker Containers

Containers can be stopped (and automatically removed) with the docker stop command followed by one or more container names. For example:
```bash
docker stop mysql adminer
```
Docker images and containers are lightweight when compared to virtual machines, but you can wipe all data using:
```bash
docker system prune -a

docker volume prune
```
Using docker-compose to Manage Containers

docker-compose can manage any number of containers without you having to enter long Docker commands. Create a docker-compose.yml file in your current folder:
```bash
version:'3.7'

services:

mysql:

environment:

- MYSQL_ROOT_PASSWORD=mysecret

image: mysql:8

container_name: mysql

volumes:

- ./data:/var/lib/mysql

networks:

- dbnet

ports:

-"3306:3306"

adminer:

image: adminer

container_name: adminer

depends_on:

- mysql

networks:

- dbnet

ports:

-"8080:8080"

networks:

dbnet:
```
Then run:
```bash
docker-compose up
```
Both MySQL and Adminer containers are launched with the same configurations as used above. Press Ctrl + C to stop and remove the containers.

**Run MySQL on Your OS**

Installing MySQL on your local development machine may be practical if you want to use a single instance across multiple projects or require the service to run on boot.

All-in-one Packages

There are some excellent all-in-one macOS, Linux, and Windows distributions which contain Apache, PHP, MySQL, phpAdmin, SSL certificates, frameworks, and other applications in a single installation package. Options include:

- [XAMPP](http://www.apachefriends.org/en/xampp.html)
- [WampServer](http://www.wampserver.com/en/)
- [EasyPHP](https://www.easyphp.org/)
- [AMPPS](https://www.ampps.com/)
- [WPN-XM](https://wpn-xm.org/)
- [Wnmp](https://github.com/wnmp/wnmp)

Most are ideal for quick PHP and MySQL development set-ups and may offer multiple editions of each service. However:

- Updates are not guaranteed. Many packages still offer older editions of MySQL.
- Developers using different OSes or tweaking configurations can introduce compatibility issues in shared codebases.
- Development and production environments can be significantly different.

All-in-one packages are best for projects with a single programmer or those who are new to web development.

Install MySQL on Linux

There are numerous ways to install MySQL on a variety of Linux distros:

- Some distros such as Ubuntu Server provide MySQL by default.
- The [official documentation](https://dev.mysql.com/doc/refman/8.0/en/linux-installation.html) provides details for installation using APT, Yum, and SLES package managers as well as RPM and Debian packages.
- Different versions of MySQL are available from the [snap store](https://snapcraft.io/mysql).

Install MySQL on macOS

MySQL can be installed on macOS 10.13 and above by [downloading the native package installer](https://dev.mysql.com/downloads/mysql/) .dmg disk image. Double-click to mount the image then double-click the .pkg file to start the [installation wizard](https://dev.mysql.com/doc/refman/8.0/en/osx-installation-pkg.html).

If you choose not to start MySQL automatically, it can be started from the icon in the System Preferences pane:

![](MacOS_Settings.png)

It is also possible to install MySQL on macOS using:

- homebrew: brew install mysql
- the [DBngin](https://dbngin.com/) management tool, or
- the [generic binaries](https://dev.mysql.com/doc/refman/8.0/en/binary-installation.html)

Install MySQL on Windows

MySQL can be installed on 64-bit editions of Windows 10 and Windows 2012 Server R2 and above. You also require the following runtimes:

- [.NET 4.5.2](https://www.microsoft.com/en-us/download/details.aspx?id=42643)
- [the Visual C++ redistributable](https://www.microsoft.com/en-us/download/details.aspx?id=52685)

The [MSI installer](https://dev.mysql.com/downloads/windows/installer/) provides the server as well as tools such as MySQL Workbench. (The smaller _"web"_ MSI installer will download packages when selected.)

Double-click the MSI file to launch the installation wizard and refer to the [MySQL documentation](https://dev.mysql.com/doc/refman/8.0/en/mysql-installer.html) for specific configuration options.

By default:

- program binaries and documentation is installed to %PROGRAMFILES%\MySQL\MySQL Server V.v\ (e.g. C:\Program Files\MySQL\MySQL Server 8.0\)
- database data is stored at %PROGRAMDATA%\MySQL\MySQL Server V.v\ (e.g. C:\ProgramData\MySQL\MySQL Server 8.0\)

A no-install [ZIP archive is also available](https://dev.mysql.com/downloads/mysql/). This can be copied to a USB drive or anywhere on a Windows system.

First, extract the contents of the ZIP to C:\mysql or a folder of your choice.

Then create a folder where database data will be stored, such as C:\mysqldata. Using a folder outside of C:\mysql is safer and allows you to upgrade application files.

Now create a my.ini file in C:\mysql which specifies the application and data folders. for example:
```editorconfig
[mysqld]

# installation path

basedir=C:/mysql

# data directory

datadir=E:/mysqldata
```
_(Forward path  __/__  slashes are required, although double  __\\__  backslashes can also be used.)_

Now initialize the data folder and create a default root user (without a password) by entering the following command at the console prompt:
```cmd
C:\mysql\bin\mysqld.exe --initialize-insecure --user=mysql
```
The server can now be started with:
```cmd
C:\mysql\bin\mysqld.exe --console
```
Use the MySQL client by entering C:\mysql\bin\mysql.exe -u root in another console. You can now issue SQL commands such as show databases; and quit by typing exit.

The server can be shut down with:
```cmd
C:\mysql\bin\mysqladmin.exe -u root shutdown
```
Optionally, MySQL can be installed as an auto-starting Windows service:
```cmd
C:\mysql\bin\mysqld.exe --install
```
The service will launch on reboot or you can enter net start mysql to start it immediately. It can be stopped using net stop mysql or managed using the  **Services**  panel in  **Windows Administrative Tools** :

![](Windows_Services.png)

The service can be fully removed using:
```cmd
net stop mysql
```
C:\mysql\bin\mysqld.exe --remove

**Overwhelming MySQL Options**

There are multiple MySQL installation options no matter what OS you use.

For those learning about MySQL, a cloud provider or all-in-one package is likely to be the easiest way to start. As your application starts to grow, consider adopting Docker in your development workflow or managing a local MySQL installation. Docker becomes increasingly practical as multiple developers join the project. Eventually, you could return to cloud-based options as your successful product evolves.