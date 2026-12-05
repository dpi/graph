# splitsh-lite, built from master at a fixed commit, as one static binary.
#
# The latest release (v2.0.0) has no excludes. The split of src/Core needs
# excludes to leave out src/Core/Adapter/Bridge (see .github/split.json).
#
# git2go v34 needs libgit2 1.5. Alpine releases with libgit2 1.5 have no
# security updates any more, so libgit2 1.5.2 is built from source, without
# HTTPS and SSH: splitsh-lite reads the local repository only. Both are linked
# into a static binary, and the final image contains that binary only.
#
#   docker build -t splitsh-lite .github/split
#   docker run --rm --user $(id -u):$(id -g) -v $PWD:/repo -w /repo splitsh-lite --prefix=src/Console
FROM golang:1.27-alpine3.24 AS build
ARG LIBGIT2_TAG=v1.5.2
ARG LIBGIT2_COMMIT=26c68a273939acc329416c3ef5aa9e61647bbb78
ARG SPLITSH_COMMIT=36e0e74cfef34487bf15f0bbaff7260b9ce9c021
RUN apk add --no-cache build-base cmake git pkgconf
RUN git clone --quiet --depth 1 --branch "$LIBGIT2_TAG" https://github.com/libgit2/libgit2.git /libgit2 \
 && test "$(git -C /libgit2 rev-parse HEAD)" = "$LIBGIT2_COMMIT" \
 && cmake -S /libgit2 -B /libgit2/build \
      -DCMAKE_BUILD_TYPE=Release \
      -DCMAKE_INSTALL_PREFIX=/usr/local \
      -DBUILD_SHARED_LIBS=OFF \
      -DBUILD_TESTS=OFF \
      -DBUILD_CLI=OFF \
      -DUSE_HTTPS=OFF \
      -DUSE_SSH=OFF \
      -DUSE_GSSAPI=OFF \
      -DUSE_NTLMCLIENT=OFF \
      -DUSE_BUNDLED_ZLIB=ON \
      -DREGEX_BACKEND=builtin \
      -DUSE_HTTP_PARSER=builtin \
 && cmake --build /libgit2/build --parallel \
 && cmake --install /libgit2/build
RUN git clone --quiet https://github.com/splitsh/lite.git /src \
 && git -C /src checkout --quiet --detach "$SPLITSH_COMMIT" \
 && cd /src \
 && CGO_ENABLED=1 go build -trimpath -ldflags '-s -w -extldflags "-static"' -o /splitsh-lite . \
 && /splitsh-lite --version
# The mounted repository can show a different owner inside the container (Docker Desktop, or a different user id), and
# libgit2 then refuses it. The repository is always mounted at /repo, so /repo is trusted. libgit2 1.5 does not accept
# the `*` wildcard.
RUN printf '[safe]\n\tdirectory = /repo\n\tdirectory = /repo/\n' > /gitconfig

FROM scratch
COPY --from=build /splitsh-lite /splitsh-lite
COPY --from=build /gitconfig /etc/gitconfig
ENTRYPOINT ["/splitsh-lite"]
