#!/usr/bin/perl
use strict;
use warnings;
use JSON;
use MIME::Base64 qw(encode_base64);
use PVE::LXC::Config;
use PVE::QemuConfig;
use PVE::QemuServer;
use PVE::QemuServer::Agent qw(agent_cmd);

# The forced command supplies only the numeric local VMID. Secrets travel on stdin.
alarm 15;
my ($id) = @ARGV;
die unless defined($id) && $id =~ /\A[1-9][0-9]{2,8}\z/;
my $line = '';
while (length($line) < 512) {
    my $n = read(STDIN, my $chunk, 512 - length($line));
    die unless defined $n;
    last unless $n;
    $line .= $chunk;
}
die if length($line) >= 512;
my $in = decode_json($line);
my $marker = $in->{marker} // '';
die unless $marker =~ /\AHomeVlad provisioning [a-f0-9]{32}\z/;
my $type = $in->{type} // 'qemu';
die unless $type eq 'qemu' || $type eq 'lxc';
my $conf = $type eq 'lxc' ? PVE::LXC::Config->load_config($id) : PVE::QemuConfig->load_config($id);
my $description = $conf->{description} // '';
$description =~ s/\s+\z//;
die if $description ne $marker || $conf->{lock} || $conf->{template};
if ($type eq 'lxc') {
    die unless $conf->{unprivileged};
    my @cmd = ('/usr/sbin/pct', 'exec', $id, '--keep-env', '0', '--');
    if (($in->{mode} // '') eq 'check') {
        system(@cmd, '/usr/bin/test', '-x', '/usr/sbin/chpasswd') == 0 or die;
        print "ready\n";
        exit 0;
    }
    die unless ($in->{mode} // '') eq 'reset' && ($in->{login} // '') eq 'root';
    my $secret = $in->{password} // '';
    die unless $secret =~ /\AHv9![a-f0-9]{32}\z/;
    # Never pass guest secrets in argv. Only the host helper may acknowledge success.
    my $pid = open(my $pipe, '|-');
    die unless defined $pid;
    if (!$pid) {
        open(STDOUT, '>', '/dev/null') or die;
        open(STDERR, '>', '/dev/null') or die;
        exec(@cmd, '/usr/sbin/chpasswd') or die;
    }
    print {$pipe} "root:$secret\n" or die;
    close($pipe) or die;
    print "changed\n";
    exit 0;
}
if (($in->{mode} // '') eq 'check') {
    agent_cmd($id, $conf, 'ping', {}, 'Agent unavailable');
    print "ready\n";
    exit 0;
}
die unless ($in->{mode} // '') eq 'reset';
my $login = $in->{login} // '';
my $password = $in->{password} // '';
die unless $login =~ /\A[A-Za-z0-9_][A-Za-z0-9_.-]{0,63}\z/;
die unless $password =~ /\AHv9![a-f0-9]{32}\z/;
agent_cmd($id, $conf, 'set-user-password', {
    username => $login, password => encode_base64($password,''), crypted => JSON::false,
}, 'Password change not confirmed');
print "changed\n";
